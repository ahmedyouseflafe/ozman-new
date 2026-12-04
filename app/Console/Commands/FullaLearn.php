<?php

namespace App\Console\Commands;

use App\Services\Assistant\FullaLearning;
use Illuminate\Console\Command;

/** Each night Fulla learns from yesterday's chats: synonyms apply on their own, rules and answers wait for approval. */
class FullaLearn extends Command
{
    protected $signature = 'fulla:learn';

    protected $description = 'Turn what happened in Fulla\'s chats into lessons (synonyms apply; rules and answers wait for the team)';

    public function handle(FullaLearning $learning): int
    {
        $done = $learning->learn();
        $this->info(json_encode($done, JSON_UNESCAPED_UNICODE));

        return isset($done['error']) ? self::FAILURE : self::SUCCESS;
    }
}
