<?php

namespace App\Console\Commands;

use App\Models\Company;
use Illuminate\Console\Command;

class RechnungVorlage extends Command
{
    protected $signature = 'rechnung:vorlage {company : Id of the company} {datei? : HTML file; leave out to go back to the default template}';

    protected $description = 'Set the invoice template of a company';

    public function handle(): int
    {
        $datei = $this->argument('datei');
        if ($datei !== null && ! is_file($datei)) {
            $this->error("{$datei} not found.");

            return self::FAILURE;
        }

        $company = Company::findOrFail($this->argument('company'));
        $company->rechnung_vorlage = $datei === null ? null : file_get_contents($datei);
        $company->save();
        $this->info("Template of {$company->firmenname} saved.");

        return self::SUCCESS;
    }
}
