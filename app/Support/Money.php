<?php

namespace App\Support;

/** Amounts in cents, shown the Belgian way: 18029 -> "€ 180,29", -14900 -> "- € 149,00". */
final class Money
{
    public static function eur(int $cents): string
    {
        return ($cents < 0 ? '- ' : '').'€ '.number_format(abs($cents) / 100, 2, ',', '.');
    }
}
