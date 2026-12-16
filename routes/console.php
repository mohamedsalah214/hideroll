<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('hideroll:purge-trash')->dailyAt('03:30')->withoutOverlapping();
Schedule::command('hideroll:clean-up')->hourly()->withoutOverlapping();
