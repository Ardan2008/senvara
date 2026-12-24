<?php

namespace Tests\Feature;

use App\Models\AIMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

class AIReportExportTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsOwner(User $user): self
    {
        return $this->withToken(JWTAuth::fromUser($user));
    }

    private function reportMessage(User $owner, string $tool = 'get_sales_summary', ?array $data = null): AIMessage
    {
        $conversation = $owner->aiConversations()->create(['title' => 'Saved report']);
        $ownerMessage = $conversation->messages()->create(['role' => 'owner', 'content' => 'Summarize sales']);

        return $conversation->messages()->create([
            'role' => 'assistant',
            'content' => 'Summary generated.',
            'reply_to_id' => $ownerMessage->id,
            'tool_used' => $tool,
            'tool_data' => $data ?? [
                'period' => '7days',
                'start_date' => '2026-12-17',
                'end_date' => '2026-12-23',
                'total_transactions' => 2,
                'total_sales' => '9950.00',
                'gross_profit' => '950.00',
            ],
        ]);
    }

    public function test_owner_can_export_persisted_report_as_pdf_and_excel(): void
    {
        $owner = User::factory()->create(['name' => '=Owner Name']);
        $message = $this->reportMessage($owner);
        $base = '/api/ai/conversations/'.$message->conversation_id.'/messages/'.$message->id.'/export/';

        $pdf = $this->actingAsOwner($owner)->get($base.'pdf');
        $pdf->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());

        $excel = $this->actingAsOwner($owner)->get($base.'xlsx');
        $excel->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringStartsWith('PK', $excel->getContent());

        $temporaryFile = tempnam(sys_get_temp_dir(), 'senvara-report-');
        $this->assertNotFalse($temporaryFile);
        try {
            file_put_contents($temporaryFile, $excel->getContent());
            $book = IOFactory::load($temporaryFile);
            $sheet = $book->getActiveSheet();
            $this->assertSame('2026-12-17 to 2026-12-23', $sheet->getCell('B4')->getValue());
            $this->assertSame(9950.0, $sheet->getCell('B11')->getValue());
            $this->assertSame('=Owner Name', $sheet->getCell('B3')->getValue());
            $this->assertSame('s', $sheet->getCell('B3')->getDataType());
            $book->disconnectWorksheets();
        } finally {
            @unlink($temporaryFile);
        }
    }

    public function test_report_export_requires_authentication_and_is_owner_scoped(): void
    {
        $owner = User::factory()->create();
        $otherOwner = User::factory()->create();
        $message = $this->reportMessage($owner);
        $url = '/api/ai/conversations/'.$message->conversation_id.'/messages/'.$message->id.'/export/pdf';

        $this->get($url)->assertUnauthorized();
        $this->actingAsOwner($otherOwner)->get($url)->assertNotFound();
    }

    public function test_invalid_formats_and_non_report_or_invalid_snapshots_are_rejected(): void
    {
        $owner = User::factory()->create();
        $valid = $this->reportMessage($owner);
        $nonReport = $this->reportMessage($owner, 'generate_promotion_idea', ['products' => []]);
        $invalid = $this->reportMessage($owner, 'get_sales_summary', [
            'total_transactions' => 1,
            'total_sales' => '9.50,00',
            'gross_profit' => '950.00',
        ]);
        $base = '/api/ai/conversations/'.$valid->conversation_id.'/messages/'.$valid->id.'/export/';

        $this->actingAsOwner($owner)->get($base.'csv')->assertUnprocessable();
        $this->actingAsOwner($owner)->get('/api/ai/conversations/'.$nonReport->conversation_id.'/messages/'.$nonReport->id.'/export/pdf')
            ->assertUnprocessable();
        $this->actingAsOwner($owner)->get('/api/ai/conversations/'.$invalid->conversation_id.'/messages/'.$invalid->id.'/export/xlsx')
            ->assertUnprocessable();
        $this->actingAsOwner($owner)->get('/api/ai/conversations/'.$valid->conversation_id.'/messages/999999/export/pdf')
            ->assertNotFound();
    }

    public function test_historical_chart_snapshot_exports_saved_values_without_recalculation(): void
    {
        $owner = User::factory()->create();
        $chart = [
            'type' => 'revenue_vs_expenses',
            'title' => 'Revenue vs. Expenses',
            'period' => 'today',
            'start_date' => '2026-12-20',
            'end_date' => '2026-12-20',
            'currency' => 'IDR',
            'has_data' => true,
            'data' => [['date' => '2026-12-20', 'revenue' => '1250.00', 'expenses' => '300.00']],
        ];
        $message = $this->reportMessage($owner, 'render_business_chart', ['__ai_charts' => [$chart]]);

        $response = $this->actingAsOwner($owner)->get('/api/ai/conversations/'.$message->conversation_id.'/messages/'.$message->id.'/export/xlsx');
        $response->assertOk();
        $this->assertStringStartsWith('PK', $response->getContent());
    }

    public function test_empty_product_report_can_be_exported_with_an_empty_data_state(): void
    {
        $owner = User::factory()->create();
        $message = $this->reportMessage($owner, 'get_top_products', [
            'period' => '30days', 'products' => [],
        ]);

        $this->actingAsOwner($owner)->get('/api/ai/conversations/'.$message->conversation_id.'/messages/'.$message->id.'/export/pdf')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }
}
