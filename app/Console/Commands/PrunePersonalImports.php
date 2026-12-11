<?php

namespace App\Console\Commands;

use App\Academic\Imports\PersonalPlans;
use Illuminate\Console\Command;

class PrunePersonalImports extends Command
{
    protected $signature = 'academic:prune-imports';

    protected $description = 'Elimina el texto y la propuesta de borradores personales vencidos.';

    public function handle(PersonalPlans $plans): int
    {
        $this->info('Borradores vencidos limpiados: '.$plans->pruneExpired());

        return self::SUCCESS;
    }
}
