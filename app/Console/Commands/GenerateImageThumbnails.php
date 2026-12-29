<?php

namespace App\Console\Commands;

use App\Actions\Images\ImageThumbnail;
use App\Actions\Images\ImageUploadFailed;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

#[Signature('images:thumbnails')]
#[Description('Create missing thumbnails for stored product photos')]
class GenerateImageThumbnails extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(ImageThumbnail $imageThumbnail): int
    {
        $created = 0;

        foreach (ImageThumbnail::Directories as $directory) {
            foreach (Storage::disk('public')->files($directory) as $path) {
                if (preg_match('/\.(webp|png|jpe?g)$/i', $path) !== 1) {
                    continue;
                }

                try {
                    $created += (int) $imageThumbnail->generate($path);
                } catch (ImageUploadFailed $exception) {
                    $this->warn($exception->getMessage().' The original is used instead.');
                }
            }
        }

        $this->info("Created {$created} new image thumbnails.");

        return self::SUCCESS;
    }
}
