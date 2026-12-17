<?php

namespace Database\Seeders;

use App\Models\DocumentType;
use Illuminate\Database\Seeder;

class DocumentTypesTableSeeder extends Seeder
{
    /** Proposed list (spec section 5.5). Safe to run again: existing types are kept. */
    public const TYPES = ['Act', 'Policy', 'Strategy or plan', 'Constitution', 'Other'];

    public function run(): void
    {
        foreach (self::TYPES as $name) {
            DocumentType::firstOrCreate(['name' => $name]);
        }
    }
}
