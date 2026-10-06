<?php

namespace App\Console\Commands;

use App\Support\Mail\MailPreviewRegistry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class MailPreview extends Command
{
    protected $signature = 'mail:preview {name? : A template name (omit for all)}';

    protected $description = 'Render email templates with fake data to storage/app/mail-previews/*.html (and .txt)';

    public function handle(): int
    {
        $names = MailPreviewRegistry::names();
        $name = $this->argument('name');

        if ($name !== null && ! in_array($name, $names, true)) {
            $this->error("Unknown template [{$name}]. Available: ".implode(', ', $names));

            return self::FAILURE;
        }

        $dir = storage_path('app/mail-previews');
        File::ensureDirectoryExists($dir);

        foreach ($name ? [$name] : $names as $n) {
            // Friendly (non-hostile) data for human review.
            $out = MailPreviewRegistry::render($n, 'Ada Nkeng');
            File::put("{$dir}/{$n}.html", $out['html']);
            File::put("{$dir}/{$n}.txt", $out['text']);
            $this->line("{$n}: {$out['subject']} -> {$dir}/{$n}.html");
        }

        return self::SUCCESS;
    }
}
