<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

#[Signature('tuneup:finalize
    {--drop : Drop the yii_imports table after truncating}
    {--force : Skip the confirmation prompt}
')]
#[Description('Truncate (and optionally drop) the yii_imports mapping table after a successful cutover.')]
class FinalizeImport extends Command
{
    public function handle(): int
    {
        if (! Schema::hasTable('yii_imports')) {
            $this->info('yii_imports table does not exist — nothing to do.');

            return self::SUCCESS;
        }

        $count = DB::table('yii_imports')->count();
        $drop = (bool) $this->option('drop');
        $force = (bool) $this->option('force');

        $action = $drop
            ? sprintf('truncate and drop yii_imports (%d rows)', $count)
            : sprintf('truncate yii_imports (%d rows)', $count);

        if (! $force && ! $this->confirm(sprintf('About to %s. Continue?', $action), false)) {
            $this->info('Aborted.');

            return self::SUCCESS;
        }

        DB::table('yii_imports')->delete();

        if ($drop) {
            Schema::drop('yii_imports');
            $this->info('yii_imports truncated and dropped.');

            return self::SUCCESS;
        }

        $this->info('yii_imports truncated.');

        return self::SUCCESS;
    }
}
