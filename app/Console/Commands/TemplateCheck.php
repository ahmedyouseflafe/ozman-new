<?php

namespace App\Console\Commands;

use App\Http\Controllers\ShopTemplateController;
use App\Models\Shop;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth, Http, URL, View};
use Illuminate\Support\ViewErrorBag;

/**
 * Walks the owner's "شكل المحل" page for one shop the way its owner would, on this server: opens the page, writes an
 * opening-film headline, reads the shop's public page to see it there, and puts everything back as it was.
 * For checking a staging deploy when no owner is at hand to sign in.
 */
class TemplateCheck extends Command
{
    protected $signature = 'ozman:template-check {--shop=demo-furniture : shop slug} {--force : run outside staging/local}';

    protected $description = 'Check the owner\'s template page end to end for one shop, then restore it';

    public function handle(): int
    {
        if (app()->environment('production') && ! $this->option('force')) {
            $this->error('Refusing to run on production without --force.');

            return self::FAILURE;
        }
        $shop = Shop::where('slug', (string) $this->option('shop'))->first();
        if (! $shop || ! $shop->user) {
            $this->error('No such shop, or it has no owner.');

            return self::FAILURE;
        }
        $before = ['template' => $shop->template, 'template_options' => $shop->template_options];
        Auth::login($shop->user);
        View::share('errors', new ViewErrorBag);
        $request = fn (string $method, array $data = []) => tap(Request::create(URL::to('/shops/'.$shop->id.'/templates'), $method, $data), function (Request $r) {
            $r->setLaravelSession(app('session.store'));
            $r->setUserResolver(fn () => Auth::user());
            app()->instance('request', $r);
        });
        $controller = app(ShopTemplateController::class);
        $ok = true;
        $say = function (string $what, bool $passed) use (&$ok) {
            $ok = $ok && $passed;
            $this->line(($passed ? 'ok   ' : 'FAIL ').$what);
        };

        try {
            $say('the shop wears: '.\App\Support\ShopTemplates::active($shop), true);
            $request('GET');
            $page = $controller->index($shop)->render();
            $films = array_keys(\App\Support\ShopTemplates::films($shop));
            $say('the owner page opens ('.strlen($page).' bytes)', strlen($page) > 5000);
            $say('it lists every look of this kind of shop', collect(array_keys(\App\Support\ShopTemplates::for($shop)))->every(fn ($key) => str_contains($page, 'value="'.$key.'"') || \App\Support\ShopTemplates::active($shop) === $key));
            $say('it offers the opening film ('.implode(', ', $films).')', $films !== [] && str_contains($page, 'name="film_key"') && str_contains($page, 'name="film_lines[0][ar]"'));
            if ($films === []) {
                return self::FAILURE;
            }

            $mark = 'فحص '.now()->format('His');
            $controller->options($request('PUT', ['film_key' => $films[0], 'film_lines' => [0 => ['ar' => $mark]]]), $shop);
            $say('a headline the owner wrote is saved', data_get($shop->fresh()->template_options, 'film.headlines.'.$films[0].'.0.ar') === $mark);
            $public = Http::timeout(30)->withHeaders(['Accept-Language' => 'ar'])->get($shop->publicUrl());
            $say('the public page answers '.$public->status(), $public->successful());
            $say('customers see that headline over the film', str_contains($public->body(), 'st-film') && str_contains($public->body(), explode(' ', $mark)[1]));

            $controller->options($request('PUT', ['film_key' => 'none']), $shop);
            $off = Http::timeout(30)->get($shop->publicUrl());
            $say('"no film" takes the film off the page', $off->successful() && ! str_contains($off->body(), 'st-film'));
        } catch (\Throwable $e) {
            $say('stopped: '.class_basename($e).' '.mb_substr($e->getMessage(), 0, 200), false);
        } finally {
            $shop->forceFill($before)->save();
            $this->line('restored: '.(($shop->fresh()->template_options == $before['template_options']) ? 'yes' : 'NO'));
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
