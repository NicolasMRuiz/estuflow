<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('m04:tick')->everyMinute()->withoutOverlapping(3);
Schedule::command('academic:prune-imports')->daily()->withoutOverlapping(3);
