<?php

namespace App\Enums;

/** Direction of a wallet movement. */
enum TransactionType: string
{
    use HasEnumHelpers;

    case Credit = 'credit';
    case Debit = 'debit';
}
