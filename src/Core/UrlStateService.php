<?php

declare(strict_types=1);

namespace KeyWP\Filter\Core;

final class UrlStateService
{
    public function toQueryArgs(array $state): array
    {
        $args = [];

        if (isset($state['kpf_price']) && is_array($state['kpf_price'])) {
            $price = $this->normalizePriceState($state['kpf_price']);
            if ($price !== []) {
                $args['kpf_price'] = $price;
            }
        }

        if (isset($state['kpf_tax']) && is_array($state['kpf_tax'])) {
            $tax = $this->normalizeTaxState($state['kpf_tax']);
            if ($tax !== []) {
                $args['kpf_tax'] = $tax;
            }
        }
        if (isset($state['kpf_flag']) && is_array($state['kpf_flag'])) {
            $flag = $this->normalizeFlagState($state['kpf_flag']);
            if ($flag !== []) {
                $args['kpf_flag'] = $flag;
            }
        }
        if (isset($state['kpf_sort']) && is_array($state['kpf_sort'])) {
            $sort = $this->normalizeSortState($state['kpf_sort']);
            if ($sort !== []) {
                $args['kpf_sort'] = $sort;
            }
        }
        if (isset($state['kpf_search']) && is_array($state['kpf_search'])) {
            $search = $this->normalizeSearchState($state['kpf_search']);
            if ($search !== []) {
                $args['kpf_search'] = $search;
            }
        }
        if (isset($state['kpf_rating']) && is_array($state['kpf_rating'])) {
            $rating = $this->normalizeRatingState($state['kpf_rating']);
            if ($rating !== []) {
                $args['kpf_rating'] = $rating;
            }
        }

        return $args;
    }

    public function currentUrlWithState(array $state): string
    {
        return add_query_arg($this->toQueryArgs($state), (string) home_url(add_query_arg([], $GLOBALS['wp']->request ?? '')));
    }

    public function resetUrl(string $baseUrl = ''): string
    {
        if ($baseUrl !== '') {
            return (string) remove_query_arg(['kpf_price', 'kpf_tax', 'kpf_flag', 'kpf_sort', 'kpf_search', 'kpf_rating', 'paged', 'page'], $baseUrl);
        }

        return (string) remove_query_arg(['kpf_price', 'kpf_tax', 'kpf_flag', 'kpf_sort', 'kpf_search', 'kpf_rating', 'paged', 'page']);
    }

    /**
     * @param array<string,mixed> $priceState
     * @return array<string,array{min:string,max:string}>
     */
    private function normalizePriceState(array $priceState): array
    {
        $normalized = [];
        foreach ($priceState as $itemId => $range) {
            $id = sanitize_key((string) $itemId);
            if ($id === '' || ! is_array($range)) {
                continue;
            }

            $min = isset($range['min']) ? trim((string) $range['min']) : '';
            $max = isset($range['max']) ? trim((string) $range['max']) : '';
            if ($min === '' && $max === '') {
                continue;
            }

            if ($min !== '' && ! is_numeric($min)) {
                $min = '';
            }
            if ($max !== '' && ! is_numeric($max)) {
                $max = '';
            }
            if ($min === '' && $max === '') {
                continue;
            }

            $normalized[$id] = [
                'min' => $min,
                'max' => $max,
            ];
        }

        return $normalized;
    }

    /**
     * @param array<string,mixed> $taxState
     * @return array<string,array<int,string>>
     */
    private function normalizeTaxState(array $taxState): array
    {
        $normalized = [];
        foreach ($taxState as $itemId => $values) {
            $id = sanitize_key((string) $itemId);
            if ($id === '') {
                continue;
            }

            $items = is_array($values) ? $values : [$values];
            $slugs = [];
            foreach ($items as $value) {
                $slug = sanitize_title((string) $value);
                if ($slug !== '') {
                    $slugs[] = $slug;
                }
            }
            if ($slugs === []) {
                continue;
            }

            $normalized[$id] = array_values(array_unique($slugs));
        }

        return $normalized;
    }

    /**
     * @param array<string,mixed> $flagState
     * @return array<string,string>
     */
    private function normalizeFlagState(array $flagState): array
    {
        $normalized = [];
        foreach ($flagState as $itemId => $value) {
            $id = sanitize_key((string) $itemId);
            if ($id === '' || empty($value)) {
                continue;
            }
            $normalized[$id] = '1';
        }

        return $normalized;
    }

    /**
     * @param array<string,mixed> $sortState
     * @return array<string,string>
     */
    private function normalizeSortState(array $sortState): array
    {
        $normalized = [];
        foreach ($sortState as $itemId => $value) {
            $id = sanitize_key((string) $itemId);
            if ($id === '') {
                continue;
            }
            $choice = sanitize_key((string) $value);
            if ($choice === '') {
                continue;
            }
            $normalized[$id] = $choice;
        }

        return $normalized;
    }

    /**
     * @param array<string,mixed> $searchState
     * @return array<string,string>
     */
    private function normalizeSearchState(array $searchState): array
    {
        $normalized = [];
        foreach ($searchState as $itemId => $value) {
            $id = sanitize_key((string) $itemId);
            if ($id === '') {
                continue;
            }
            $term = sanitize_text_field((string) $value);
            $term = trim($term);
            if ($term === '') {
                continue;
            }
            $normalized[$id] = $term;
        }

        return $normalized;
    }

    /**
     * @param array<string,mixed> $ratingState
     * @return array<string,string>
     */
    private function normalizeRatingState(array $ratingState): array
    {
        $normalized = [];
        foreach ($ratingState as $itemId => $value) {
            $id = sanitize_key((string) $itemId);
            if ($id === '') {
                continue;
            }
            $rating = absint($value);
            if ($rating < 1 || $rating > 5) {
                continue;
            }
            $normalized[$id] = (string) $rating;
        }

        return $normalized;
    }
}
