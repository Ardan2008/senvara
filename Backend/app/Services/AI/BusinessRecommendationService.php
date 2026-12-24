<?php

namespace App\Services\AI;

use App\Models\AIMessage;
use App\Models\BusinessRecommendation;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class BusinessRecommendationService
{
    public function __construct(private readonly BusinessToolsService $businessTools) {}

    /** Generate current recommendations only from deterministic owner-scoped business data. */
    public function generateCurrent(User $owner): Collection
    {
        $sales = $this->businessTools->getSalesSummary($owner, '30days');
        $profit = $this->businessTools->calculateProfit($owner, '30days');
        $products = $this->businessTools->getTopProducts($owner, '30days');
        $lowStock = $this->businessTools->getLowStockProducts($owner);
        $expenses = $this->businessTools->getExpenseSummary($owner, '30days');

        return $this->persistCandidates($owner, $this->candidatesFromVerifiedResults($owner, [
            ['tool' => 'get_sales_summary', 'data' => $sales],
            ['tool' => 'calculate_profit', 'data' => $profit],
            ['tool' => 'get_top_products', 'data' => $products],
            ['tool' => 'get_low_stock_products', 'data' => $lowStock],
            ['tool' => 'get_expense_summary', 'data' => $expenses],
        ]));
    }

    /** Capture deterministic recommendations from a completed assistant tool result. */
    public function captureAssistantMessage(User $owner, AIMessage $message): Collection
    {
        if (
            $message->role !== 'assistant' ||
            $message->tool_used === null ||
            ! $message->conversation()->where('user_id', $owner->id)->exists()
        ) {
            return collect();
        }

        $data = $message->tool_data ?? [];
        $tool = $message->tool_used;
        if ($tool === 'render_business_chart') {
            $results = collect($data['__ai_charts'] ?? [])->filter(fn ($chart) => is_array($chart))->map(fn ($chart) => [
                'tool' => match ($chart['type'] ?? null) {
                    'sales_trend', 'revenue_vs_expenses', 'top_products' => $chart['type'],
                    default => null,
                },
                'data' => $chart,
            ])->filter(fn ($result) => $result['tool'] !== null)->all();
        } else {
            $results = [['tool' => $tool, 'data' => $data]];
        }

        $candidates = $this->candidatesFromVerifiedResults($owner, $results);

        return $this->persistCandidates(
            $owner,
            $candidates,
            $message->conversation_id,
            $message->id
        );
    }

    /** @param list<array{tool:?string,data:array}> $results
     * @return list<array{type:string,title:string,description:string,reasoning:string,priority:string,supporting_data:array}>
     */
    private function candidatesFromVerifiedResults(User $owner, array $results): array
    {
        $candidates = [];
        foreach ($results as $result) {
            $data = $result['data'];
            $tool = $result['tool'];

            if ($tool === 'get_low_stock_products' && ($data['products'] ?? []) !== []) {
                $products = array_slice($data['products'], 0, 20);
                $candidates[] = $this->candidate(
                    'low_stock',
                    'Review low-stock products',
                    'Review replenishment needs for '.count($data['products']).' products at or below their minimum stock level.',
                    'The current owner-scoped inventory snapshot contains products whose stock has reached the configured minimum.',
                    collect($products)->contains(fn ($product) => (int) ($product['stock'] ?? 0) <= 1) ? 'high' : 'medium',
                    ['products' => $products, 'total' => (int) ($data['total'] ?? count($data['products']))]
                );
            }

            if ($tool === 'get_top_products' || $tool === 'top_products') {
                $productRows = $data['products'] ?? $data['data'] ?? [];
                if ($productRows === []) {
                    continue;
                }
                $top = $productRows[0];
                $isChart = $tool === 'top_products';
                $supporting = [
                    'period' => $data['period'] ?? '30days',
                    'products' => array_map(fn ($product) => array_filter([
                        'product_name' => $product['product_name'] ?? '',
                        'sku' => $product['sku'] ?? null,
                        'total_quantity' => (int) ($product['total_quantity'] ?? $product['quantity_sold'] ?? 0),
                        'total_sales' => isset($product['total_sales']) ? (string) $product['total_sales'] : null,
                    ], fn ($value) => $value !== null), array_slice($productRows, 0, 5)),
                ];
                $candidates[] = $this->candidate(
                    'top_products',
                    'Review your best-selling products',
                    'Review availability and merchandising for '.$top['product_name'].' and the other products with the highest recorded unit sales.',
                    'The owner-scoped sales snapshot ranks these products by recorded quantities sold for '.$supporting['period'].'.',
                    'medium',
                    $supporting
                );

                foreach ($isChart ? [] : array_slice($productRows, 0, 5) as $product) {
                    $productId = $product['product_id'] ?? null;
                    if (! is_int($productId)) {
                        continue;
                    }
                    $inventoryProduct = $owner->products()
                        ->whereKey($productId)
                        ->where('is_active', true)
                        ->first(['id', 'name', 'stock', 'minimum_stock']);
                    if ($inventoryProduct === null || $inventoryProduct->stock <= $inventoryProduct->minimum_stock) {
                        continue;
                    }

                    $candidates[] = $this->candidate(
                        'promotion_opportunity',
                        'Review a promotion for '.$inventoryProduct->name,
                        'Consider whether a promotion is appropriate for '.$inventoryProduct->name.', which has recorded sales and stock above its minimum level.',
                        'The product appears in the owner-scoped top-sales results and its current stock is above its configured minimum. This is a review suggestion only.',
                        'low',
                        [
                            'product_name' => $inventoryProduct->name,
                            'sku' => $product['sku'] ?? '',
                            'quantity_sold' => (int) ($product['total_quantity'] ?? 0),
                            'stock' => $inventoryProduct->stock,
                            'minimum_stock' => $inventoryProduct->minimum_stock,
                            'period' => $data['period'] ?? '30days',
                        ]
                    );
                }
            }

            if ($tool === 'get_sales_summary' && (int) ($data['total_transactions'] ?? 0) > 0) {
                $candidates[] = $this->candidate(
                    'sales_performance',
                    'Review sales performance',
                    'Review the recorded sales activity and gross profit for '.$this->period($data).'.',
                    'The verified sales summary contains '.$data['total_transactions'].' transactions and sales of IDR '.$data['total_sales'].'.',
                    'low',
                    [
                        'period' => $data['period'] ?? '7days',
                        'start_date' => $data['start_date'] ?? null,
                        'end_date' => $data['end_date'] ?? null,
                        'total_transactions' => (int) $data['total_transactions'],
                        'total_sales' => (string) $data['total_sales'],
                        'gross_profit' => (string) $data['gross_profit'],
                    ]
                );
            }

            if ($tool === 'calculate_profit' && ((string) ($data['total_sales'] ?? '0.00') !== '0.00' || (string) ($data['total_cost'] ?? '0.00') !== '0.00')) {
                $candidates[] = $this->candidate(
                    'profit_review',
                    'Review recorded costs and profit',
                    'Review recorded product costs, gross profit, and expenses for '.$this->period($data).'.',
                    'This recommendation uses saved sales cost, gross profit, and expense calculations. Estimated net profit includes recorded expenses only.',
                    'medium',
                    [
                        'period' => $data['period'] ?? '7days',
                        'start_date' => $data['start_date'] ?? null,
                        'end_date' => $data['end_date'] ?? null,
                        'total_sales' => (string) $data['total_sales'],
                        'total_cost' => (string) $data['total_cost'],
                        'gross_profit' => (string) $data['gross_profit'],
                        'total_expenses' => (string) $data['total_expenses'],
                        'estimated_net_profit' => (string) $data['estimated_net_profit'],
                    ]
                );
            }

            if ($tool === 'get_expense_summary' && (int) ($data['total_transactions'] ?? 0) > 0) {
                $categories = $data['categories'] ?? [];
                $largest = $categories[0] ?? null;
                $description = is_array($largest)
                    ? 'Review the recorded '.$largest['category'].' expense category, which totals IDR '.$largest['total_amount'].' for '.$this->period($data).'.'
                    : 'Review recorded expense categories for '.$this->period($data).'.';
                $candidates[] = $this->candidate(
                    'expense_management',
                    'Review recorded expenses',
                    $description,
                    'The owner-scoped expense summary contains '.$data['total_transactions'].' recorded transactions totaling IDR '.$data['total_expenses'].'.',
                    'low',
                    [
                        'period' => $data['period'] ?? '7days',
                        'start_date' => $data['start_date'] ?? null,
                        'end_date' => $data['end_date'] ?? null,
                        'total_transactions' => (int) $data['total_transactions'],
                        'total_expenses' => (string) $data['total_expenses'],
                        'categories' => array_slice($categories, 0, 20),
                    ]
                );
            }

            if ($tool === 'sales_trend' && ($data['has_data'] ?? false)) {
                $candidates[] = $this->candidate(
                    'sales_performance', 'Review sales performance',
                    'Review the recorded daily sales pattern for '.$this->period($data).'.',
                    'This snapshot contains owner-scoped daily sales revenue from saved transactions.',
                    'low', ['period' => $data['period'], 'start_date' => $data['start_date'], 'end_date' => $data['end_date'], 'data' => $data['data']]
                );
            }

            if ($tool === 'revenue_vs_expenses' && ($data['has_data'] ?? false)) {
                $candidates[] = $this->candidate(
                    'expense_management', 'Review revenue and expenses',
                    'Review recorded revenue and expense activity for '.$this->period($data).'.',
                    'This saved comparison snapshot contains daily totals from owner-scoped business records.',
                    'low', ['period' => $data['period'], 'start_date' => $data['start_date'], 'end_date' => $data['end_date'], 'data' => $data['data']]
                );
            }
        }

        return $candidates;
    }

    private function candidate(string $type, string $title, string $description, string $reasoning, string $priority, array $supportingData): array
    {
        return [
            'type' => $type,
            'title' => $title,
            'description' => $description,
            'reasoning' => $reasoning,
            'priority' => $priority,
            'supporting_data' => $supportingData,
        ];
    }

    private function persistCandidates(User $owner, array $candidates, ?int $conversationId = null, ?int $messageId = null): Collection
    {
        $created = collect();
        foreach ($candidates as $candidate) {
            $snapshot = json_encode([$candidate['type'], $candidate['supporting_data']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $recommendation = BusinessRecommendation::query()->firstOrCreate(
                ['user_id' => $owner->id, 'finding_hash' => hash('sha256', $snapshot)],
                [
                    'source_conversation_id' => $conversationId,
                    'source_message_id' => $messageId,
                    'recommendation_type' => $candidate['type'],
                    'title' => $candidate['title'],
                    'description' => $candidate['description'],
                    'reasoning' => $candidate['reasoning'],
                    'priority' => $candidate['priority'],
                    'status' => 'pending',
                    'supporting_data' => $candidate['supporting_data'],
                    'data_snapshot_at' => Carbon::now('Asia/Jakarta'),
                ]
            );
            if ($recommendation->wasRecentlyCreated) {
                $created->push($recommendation);
            }
        }

        return $created;
    }

    private function period(array $data): string
    {
        if (isset($data['start_date'], $data['end_date'])) {
            return $data['start_date'].' to '.$data['end_date'];
        }

        return match ($data['period'] ?? null) {
            'today' => 'today', '7days' => 'the last 7 days', '30days' => 'the last 30 days', default => 'the available period',
        };
    }
}
