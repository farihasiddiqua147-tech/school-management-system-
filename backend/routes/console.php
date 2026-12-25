<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('schools:expire-subscriptions')->dailyAt('00:15')->withoutOverlapping();
