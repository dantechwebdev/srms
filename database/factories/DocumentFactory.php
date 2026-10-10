<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class DocumentFactory extends Factory
{
    public function definition(): array
    {
        static $sequence = 0;
        $sequence++;

        return [
            'title'             => "Test Document {$sequence}",
            'category'          => 'other',
            'owner_type'        => null,
            'owner_id'          => null,
            'file_path'         => "documents/test/{$sequence}.pdf",
            'original_filename' => "document-{$sequence}.pdf",
            'mime_type'         => 'application/pdf',
            'size_bytes'        => 1024,
            'visibility'        => 'staff',
            'uploaded_by'       => null,
        ];
    }
}
