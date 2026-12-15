<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Dọn dẹp định kỳ các Sanctum access token đã hết hạn quá 24 giờ
Schedule::command('sanctum:prune-expired --hours=24')->daily();
