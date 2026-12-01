<?php

namespace App\Console\Commands;

use App\Models\Shop;
use App\Services\Products\PhotoStudio;
use Illuminate\Console\Command;

/** Sends one test photo to the photo studio and prints how it went (and the picture, to look at it elsewhere). */
class PhotoStudioCheck extends Command
{
    protected $signature = 'ozman:photo-check {--style=white} {--shop= : A shop id, for the scene of its kind} {--dump : Print the picture as base64 between IMAGE-BEGIN and IMAGE-END}';

    protected $description = 'Check the product photo studio (Photoroom) on this server';

    public function handle(PhotoStudio $studio): int
    {
        if (! $studio->configured()) {
            $this->error('PHOTOROOM_API_KEY is not set.');

            return self::FAILURE;
        }
        $this->line('Photo studio: Photoroom'.($studio->sandbox() ? ' (sandbox: watermarked, 100 a day)' : '').', '.$studio->dailyLimit().' photos a shop a day.');
        $shop = $this->option('shop') ? Shop::findOrFail((int) $this->option('shop')) : new Shop(['catalog_type' => 'restaurant']);
        $started = microtime(true);
        try {
            $picture = $studio->enhance($this->samplePhoto(), (string) $this->option('style'), $shop);
        } catch (\Throwable $e) {
            $this->error('Failed: '.mb_substr($e->getMessage(), 0, 400));

            return self::FAILURE;
        }
        if ($this->option('dump')) {
            $this->line('IMAGE-BEGIN');
            $this->line(chunk_split(base64_encode($picture), 76, "\n"));
            $this->line('IMAGE-END');
        }
        $this->line(sprintf('OK: %d KB picture in %.1fs', intdiv(strlen($picture), 1024), microtime(true) - $started));

        return self::SUCCESS;
    }

    /** A plain "product" (a red mug on a cluttered grey table) drawn here, so the check needs no upload. */
    private function samplePhoto(): string
    {
        $image = imagecreatetruecolor(800, 800);
        imagefill($image, 0, 0, imagecolorallocate($image, 150, 145, 140));
        imagefilledrectangle($image, 0, 560, 800, 800, imagecolorallocate($image, 110, 90, 70));
        imagefilledrectangle($image, 60, 80, 220, 300, imagecolorallocate($image, 90, 120, 160));
        imagefilledrectangle($image, 290, 300, 510, 620, imagecolorallocate($image, 200, 30, 40));
        imagefilledellipse($image, 400, 300, 220, 60, imagecolorallocate($image, 230, 60, 70));
        imagesetthickness($image, 22);
        imagearc($image, 520, 450, 110, 160, 270, 90, imagecolorallocate($image, 200, 30, 40));
        ob_start();
        imagejpeg($image, null, 90);

        return (string) ob_get_clean();
    }
}
