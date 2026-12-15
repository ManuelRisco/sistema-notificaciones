<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

Schedule::command('alertas:procesar')
    ->everyFiveMinutes()
    ->withoutOverlapping();
