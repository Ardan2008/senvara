<?php

namespace Tests\Unit;

use App\Services\AI\CatalogPromptBuilder;
use App\Services\AI\CatalogPromptTooLargeException;
use PHPUnit\Framework\TestCase;

class CatalogPromptBuilderTest extends TestCase
{
    public function test_product_is_accepted_when_serialized_prompt_is_exactly_at_budget(): void
    {
        $product = [
            'name' => 'Produk <Spesial>',
            'selling_price' => 12500.0,
            'stock' => 5,
        ];
        $prefix = '{"total":1,"products":[';
        $encodedProduct = json_encode($product, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $escapedProduct = str_replace(['<', '>'], ['&lt;', '&gt;'], $encodedProduct);
        $escapedPrefix = str_replace(['<', '>'], ['&lt;', '&gt;'], $prefix);
        $overhead = 73;
        $exactBudget = $overhead + strlen($escapedPrefix) + strlen($escapedProduct) + strlen(']}');

        $builder = new CatalogPromptBuilder(1, $overhead, $exactBudget);
        $builder->append($product);

        $this->assertSame(
            $prefix.$encodedProduct.']}',
            $builder->encodedData()
        );
    }

    public function test_product_over_budget_is_rejected_without_adding_partial_data(): void
    {
        $product = ['name' => str_repeat('x', 100)];
        $prefix = '{"total":1,"products":[';
        $encodedProduct = json_encode($product, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $overhead = 73;
        $exactBudget = $overhead + strlen($prefix) + strlen($encodedProduct) + strlen(']}');
        $builder = new CatalogPromptBuilder(1, $overhead, $exactBudget - 1);

        try {
            $builder->append($product);
            $this->fail('Expected catalog prompt overflow.');
        } catch (CatalogPromptTooLargeException) {
            $this->assertSame($prefix.']}', $builder->encodedData());
        }
    }
}
