<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

class BankSettings extends Settings
{
    public string $iban;
    public string $bic;
    public string $account_holder;

    public static function group(): string
    {
        return 'general';
    }
}
