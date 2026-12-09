<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('ai:recover-stale-logs --minutes=15')
    ->everyFiveMinutes()
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping(10);
