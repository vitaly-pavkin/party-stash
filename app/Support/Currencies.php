<?php

namespace App\Support;

final class Currencies
{
    /**
     * @var array<string, string>
     */
    public const LABELS = [
        'RUB' => 'RUB · рубль',
        'USD' => 'USD · доллар',
        'EUR' => 'EUR · евро',
        'GBP' => 'GBP · фунт',
        'KZT' => 'KZT · тенге',
        'THB' => 'THB · бат',
        'TRY' => 'TRY · лира',
        'GEL' => 'GEL · лари',
    ];

    /**
     * @return list<string>
     */
    public static function codes(): array
    {
        return array_keys(self::LABELS);
    }

    /**
     * @return list<array{code: string, label: string}>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::LABELS as $code => $label) {
            $options[] = [
                'code' => $code,
                'label' => $label,
            ];
        }

        return $options;
    }
}
