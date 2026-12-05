<?php

namespace Modules\Central\Console;

use Illuminate\Console\Command;

class GeneratePairingKey extends Command
{
    protected $signature = 'panel:pairing-key';

    protected $description = 'Generate an installation-specific credential for pairing over HTTPS';

    public function handle(): void
    {
        $secret = bin2hex(random_bytes(32));
        $this->line('Central secret: '.$secret);
        $this->line('Store SHA-256: '.hash('sha256', $secret));
    }
}
