<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('vault:purge-trash')->dailyAt('03:30')->withoutOverlapping();
Schedule::command('vault:clean-up')->hourly()->withoutOverlapping();
