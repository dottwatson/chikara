<?php

namespace Chikara\DataTables;

/**
 * Normalize the option list of a select filter into value/label pairs.
 *
 * A row that already has "value" and "label" keys is kept. Any other row uses the array key as the
 * value and the row as the label. Both are cast to string.
 */
final class FilterOptions
{
    /**
     * Turn a mixed option array into a list of value/label pairs.
     *
     * @param  array<mixed>  $options  Either a list of arrays with "value" and "label", or a map of value => label.
     * @return list<array{value: string, label: string}> One pair per input row, in the same order.
     */
    public function normalize(array $options): array
    {
        $normalized = [];

        foreach ($options as $key => $value) {
            if (is_array($value) && array_key_exists('value', $value) && array_key_exists('label', $value)) {
                $normalized[] = [
                    'value' => (string) $value['value'],
                    'label' => (string) $value['label'],
                ];

                continue;
            }

            $normalized[] = [
                'value' => (string) $key,
                'label' => (string) $value,
            ];
        }

        return $normalized;
    }
}
