<?php

namespace App\Services\AI;

use JsonException;

class CatalogPromptBuilder
{
    private string $encodedProducts = '';

    private int $productCount = 0;

    private string $productsPrefix;

    private int $promptBytes = 0;

    public function __construct(
        private readonly int $total,
        private readonly int $promptOverheadBytes,
        private readonly int $maxPromptBytes
    ) {
        $this->productsPrefix = '{"total":'.$total.',"products":[';

        $this->promptBytes = $this->promptOverheadBytes
            + strlen($this->escape($this->productsPrefix))
            + strlen(']}');

        if ($this->promptBytes > $this->maxPromptBytes) {
            throw new CatalogPromptTooLargeException;
        }
    }

    /**
     * Add one prompt-ready product if the complete prompt will remain within its byte budget.
     *
     * @throws JsonException
     */
    public function append(array $product): void
    {
        $encodedProduct = json_encode($product, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $separator = $this->productCount > 0 ? ',' : '';
        $nextPromptBytes = $this->promptBytes
            + strlen($separator)
            + strlen($this->escape($encodedProduct));

        if ($nextPromptBytes > $this->maxPromptBytes) {
            throw new CatalogPromptTooLargeException;
        }

        $this->encodedProducts .= $separator.$encodedProduct;
        $this->productCount++;
        $this->promptBytes = $nextPromptBytes;
    }

    public function encodedData(): string
    {
        return $this->productsPrefix.$this->encodedProducts.']}';
    }

    private function escape(string $value): string
    {
        return str_replace(['<', '>'], ['&lt;', '&gt;'], $value);
    }
}
