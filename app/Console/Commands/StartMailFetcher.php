<?php

namespace App\Console\Commands;

use App\Jobs\FetchMailTmMessages;
use Illuminate\Console\Command;

class StartMailFetcher extends Command
{
    protected $signature = 'cmf:start';

    protected $aliases = ['tempmail:start', 'mailtm:start'];

    protected $description = 'Dispatch job FetchMailTmMessages (Cloud Mail Flare fetcher) ke queue.';

    public function handle()
    {
        FetchMailTmMessages::dispatch();
        $this->info('✅ FetchMailTmMessages job berhasil di-dispatch!');
        $this->info('   Job akan berjalan terus setiap 5 detik di background.');
        $this->info('   Pastikan `php artisan queue:work` sudah berjalan di terminal lain.');
    }
}
