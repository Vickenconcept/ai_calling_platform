<?php

namespace App\Console\Commands;

use App\Calling\Voice\RetellVoiceImporter;
use Illuminate\Console\Command;

class ImportRetellVoices extends Command
{
    protected $signature = 'calling:import-retell-voices';

    protected $description = 'Bring the Nigerian ElevenLabs library voices into Retell, so calls on Retell sound as local as calls on ElevenLabs.';

    public function handle(RetellVoiceImporter $importer): int
    {
        $result = $importer->run();

        if (! $result['ready']) {
            $this->error('Retell is not set up, so there is nothing to bring the voices into.');

            return self::FAILURE;
        }

        foreach ($result['added'] as $label => $id) {
            $this->info("{$label} is now {$id} on Retell.");
        }
        foreach ($result['failed'] as $label => $message) {
            $this->warn("Could not bring in {$label}: {$message}");
        }

        return $result['failed'] ? self::FAILURE : self::SUCCESS;
    }
}
