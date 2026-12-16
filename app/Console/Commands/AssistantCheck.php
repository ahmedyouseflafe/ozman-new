<?php

namespace App\Console\Commands;

use App\Models\{AssistantConversation, Shop};
use App\Services\Assistant\{CustomerAssistant, CustomerAssistantTools, ShopAssistant};
use Illuminate\Console\Command;

/** Asks the shop owner's assistant one question against the real Claude API, to check it works on a server. */
class AssistantCheck extends Command
{
    protected $signature = 'ozman:assistant-check {question=شو أكثر 3 منتجات عندي وأسعارها؟} {--shop=demo-clothing} {--force : run outside staging/local} {--photo= : a picture inside the project (e.g. resources/demo/furniture/plant.jpg) sent with the question} {--confirm : press confirm on what the assistant proposed, as the owner} {--keep : keep the conversation, so it shows in the owner\'s app} {--customer : ask the customers\' shopping assistant instead} {--as= : with --customer, the email of the account that asks (default: the shop owner)} {--robot : with --customer, ask as if spoken to Fulla the robot in the app}';

    protected $description = 'Ask the shop assistant one question and print the answer (the conversation is deleted afterwards).';

    public function handle(ShopAssistant $assistant): int
    {
        if (app()->environment('production') && ! $this->option('force')) {
            $this->error('Refusing to run on production without --force.');

            return self::FAILURE;
        }
        if (! $assistant->enabled()) {
            $this->error('The assistant is not enabled (no ANTHROPIC_API_KEY, or SHOP_ASSISTANT_ENABLED=false).');

            return self::FAILURE;
        }
        $shop = Shop::where('slug', $this->option('shop'))->first();
        if (! $shop || ! $shop->user) {
            $this->error('Shop not found or has no owner: '.$this->option('shop'));

            return self::FAILURE;
        }
        if ($this->option('customer')) {
            return $this->customer(app(CustomerAssistant::class), $shop);
        }
        $conversation = AssistantConversation::create(['kind' => 'shop_owner', 'shop_id' => $shop->id, 'user_id' => $shop->user->id, 'title' => 'server check']);
        $started = microtime(true);
        try {
            $photo = null;
            if ($this->option('photo')) {
                $path = realpath(base_path((string) $this->option('photo')));
                if (! $path || ! str_starts_with($path, base_path()) || ! is_file($path)) {
                    $this->error('No such picture inside the project: '.$this->option('photo'));

                    return self::FAILURE;
                }
                $photo = new \Illuminate\Http\UploadedFile($path, basename($path), mime_content_type($path) ?: null, null, true);
            }
            $message = $assistant->reply($conversation, $shop, $shop->user, (string) $this->argument('question'), $photo);
            $this->line('Shop: '.$shop->name);
            $this->line('Tools: '.(implode(', ', $message->tools ?? []) ?: '-'));
            $this->line(sprintf('Tokens: %d in / %d out · %.1fs', $message->input_tokens, $message->output_tokens, microtime(true) - $started));
            $this->line('Proposals: '.$message->actions()->count());
            $this->newLine();
            $this->line($message->content);
            foreach ($message->actions()->get() as $action) {
                $this->newLine();
                $this->line('Proposal ['.$action->type.']: '.$action->summary);
                foreach (['name', 'description'] as $field) {
                    foreach ((array) ($action->payload[$field] ?? []) as $lang => $text) {
                        $this->line("  {$field}.{$lang}: {$text}");
                    }
                }
                if ($this->option('confirm')) {
                    $this->line('Confirmed → '.app(\App\Services\Assistant\ShopAssistantActions::class)->confirm($action, $shop->user, request()).' ('.$action->fresh()->status.')');
                }
            }

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('Failed: '.$e->getMessage());

            return self::FAILURE;
        } finally {
            if (! $this->option('keep')) {
                $conversation->delete();
            }
        }
    }

    private function customer(CustomerAssistant $assistant, Shop $shop): int
    {
        $asker = $this->option('as') ? \App\Models\User::where('email', $this->option('as'))->first() : $shop->user;
        if (! $asker) {
            $this->error('No account with that email.');

            return self::FAILURE;
        }
        $conversation = AssistantConversation::create(['kind' => 'customer', 'user_id' => $asker->id, 'title' => 'server check']);
        $started = microtime(true);
        try {
            $message = $assistant->reply($conversation, $asker, (string) $this->argument('question'), null, (bool) $this->option('robot'));
            $cards = CustomerAssistantTools::cardsFor($message->attachments);
            $this->line('Customer assistant');
            $this->line('Tools: '.(implode(', ', $message->tools ?? []) ?: '-'));
            $this->line(sprintf('Tokens: %d in / %d out · %.1fs', $message->input_tokens, $message->output_tokens, microtime(true) - $started));
            $this->line('Product cards: '.collect($cards['products'])->map(fn ($p) => $p['name'].' ('.($p['shop']['name'] ?? '').')')->implode(' | '));
            $this->line('Shop cards: '.collect($cards['shops'])->pluck('name')->implode(' | '));
            $this->line('Basket: '.collect($cards['basket']['lines'] ?? [])->map(fn ($l) => $l['qty'].'× '.$l['product']['name'].' ('.($l['shop']['name'] ?? '').')')->implode(' | ')
                .(empty($cards['basket']['skipped']) ? '' : ' · skipped: '.implode('، ', $cards['basket']['skipped'])));
            $this->line('Guide: '.collect($cards['guide'] ?? [])->map(fn ($s) => $s['spot'].' «'.$s['say'].'»')->implode(' → '));
            $this->newLine();
            $this->line($message->content);

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('Failed: '.$e->getMessage());

            return self::FAILURE;
        } finally {
            if (! $this->option('keep')) {
                $conversation->delete();
            }
        }
    }
}
