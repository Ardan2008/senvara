<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AI\BusinessToolsService;
use App\Services\AI\GeminiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Throwable;

class AIController extends Controller
{
    public function __construct(
        protected GeminiService $geminiService,
        protected BusinessToolsService $businessToolsService
    ) {}

    public function chat(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'message' => ['required', 'string', 'min:3', 'max:2000'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        /** @var User $user */
        $user = auth('api')->user();

        if (!$user) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthenticated.',
            ], 401);
        }

        try {
            $message = trim($request->input('message'));

            $availableTools = [
                'get_sales_summary',
                'get_top_products',
                'calculate_profit',
                'generate_promotion_idea',
                'get_low_stock_products',
                'get_expense_summary',
            ];

            $prompt = $this->buildPrompt(
                $message,
                $availableTools
            );

            $aiResponse = $this->geminiService
                ->generateContent($prompt, true);

            $toolRequest = $this->extractToolRequest($aiResponse);

            if ($toolRequest === null) {
                return response()->json([
                    'status' => 'success',
                    'message' => 'AI response generated successfully.',
                    'data' => [
                        'answer' => $aiResponse,
                        'tool_used' => null,
                        'tool_data' => null,
                    ],
                ]);
            }

            $toolData = $this->executeTool(
                $user,
                $toolRequest
            );

            $finalPrompt = $this->buildFinalPrompt(
                $message,
                $toolRequest['name'],
                $toolData
            );

            $finalAnswer = $this->geminiService
                ->generateContent($finalPrompt);

            return response()->json([
                'status' => 'success',
                'message' => 'AI response generated successfully.',
                'data' => [
                    'answer' => $finalAnswer,
                    'tool_used' => $toolRequest['name'],
                    'tool_data' => $toolData,
                ],
            ]);

        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'status' => 'error',
                'message' => 'The AI assistant is temporarily unavailable.',
            ], 503);
        }
    }

    private function buildPrompt(
        string $message,
        array $availableTools
    ): string {
        return implode("\n", [
            'You are SENVARA, an AI business assistant for UMKM owners.',
            'Understand the user question and decide whether business data is required.',
            'You must never invent business numbers or claim to have accessed data.',
            'You cannot modify products, prices, stock, sales, or expenses.',
            'You cannot execute SQL, code, or access databases directly.',
            'Only use the following allowlisted tools:',
            implode(', ', $availableTools),
            '',
            'If a tool is needed, respond with ONLY valid JSON:',
            '{"tool":"tool_name","arguments":{"period":"7days"}}',
            '',
            'For get_sales_summary, calculate_profit, get_top_products, and get_expense_summary,',
            'the period can be today, 7days, or 30days.',
            '',
            'For requests to list, display, or inspect the user products, prices, cost prices, or stock quantities,',
            'always use generate_promotion_idea without product_id.',
            'When the user asks to see all products, retrieve the available active products using generate_promotion_idea.',
            'You may use generate_promotion_idea to retrieve product data even when the user does not ask for a promotion.',
            'For generate_promotion_idea, do not guess or invent product_id.',
            'If the user mentions a product by name, call the tool without product_id.',
            'The tool will return available active products. Select the matching product by name from the returned data.',
            'Only use product_id when an exact product ID is explicitly provided by the user.',
            '',
            'For get_low_stock_products, no arguments are required.',
            '',
            'If no tool is needed, answer normally in Indonesian.',
            'Never output JSON for an ordinary conversational answer.',
            '',
            'User question:',
            $message,
        ]);
    }

    private function extractToolRequest(string $response): ?array
    {
        $decoded = json_decode($response, true);

        if (!is_array($decoded) || !isset($decoded['tool'])) {
            return null;
        }

        if (!is_string($decoded['tool'])) {
            throw new \RuntimeException('Invalid tool request.');
        }

        if (!isset($decoded['arguments']) ||
            !is_array($decoded['arguments'])) {
            throw new \RuntimeException('Invalid tool arguments.');
        }

        return [
            'name' => $decoded['tool'],
            'arguments' => $decoded['arguments'],
        ];
    }

    private function executeTool(
        User $user,
        array $toolRequest
    ): array {
        $name = $toolRequest['name'];
        $arguments = $toolRequest['arguments'];

        $period = $arguments['period'] ?? '7days';

        if (!in_array($period, ['today', '7days', '30days'], true)) {
            throw new \InvalidArgumentException('Invalid period.');
        }

        return match ($name) {
            'get_sales_summary' =>
                $this->businessToolsService->getSalesSummary(
                    $user,
                    $period
                ),

            'get_top_products' =>
                $this->businessToolsService->getTopProducts(
                    $user,
                    $period
                ),

            'calculate_profit' =>
                $this->businessToolsService->calculateProfit(
                    $user,
                    $period
                ),

            'generate_promotion_idea' =>
                $this->businessToolsService->generatePromotionIdea(
                    $user,
                    isset($arguments['product_id'])
                        ? (int) $arguments['product_id']
                        : null
                ),

            'get_low_stock_products' =>
                $this->businessToolsService->getLowStockProducts(
                    $user
                ),

            'get_expense_summary' =>
                $this->businessToolsService->getExpenseSummary(
                    $user,
                    $period
                ),

            default => throw new \InvalidArgumentException(
                'Tool is not allowed.'
            ),
        };
    }

    private function buildFinalPrompt(
        string $question,
        string $toolName,
        array $toolData
    ): string {
        return implode("\n", [
            'You are SENVARA, an Indonesian UMKM business assistant.',
            'Answer the user based ONLY on the supplied tool data.',
            'Do not invent, estimate, or alter numerical values.',
            'Explain financial metrics clearly.',
            'If estimated_net_profit appears, explain that it only includes recorded expenses.',
            'Do not claim that you changed any business data.',
            '',
            'Tool used: ' . $toolName,
            'Tool data:',
            json_encode($toolData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
            '',
            'User question:',
            $question,
        ]);
    }
}
