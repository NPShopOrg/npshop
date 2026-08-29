<?php

namespace App\Observers;

use App\Models\Save;
use App\Services\Social\ActivityRecorder;

class SaveObserver
{
    public function __construct(private ActivityRecorder $recorder)
    {
    }

    public function saved(Save $save): void
    {
        if ($save->progress_percent === null) {
            return;
        }

        // Só recalcula quando há sinal novo de progresso/leitura.
        if (!$save->wasRecentlyCreated
            && !$save->wasChanged('progress_percent')
            && !$save->wasChanged('parsed_stats')) {
            return;
        }

        $this->recorder->syncSave($save);
    }
}
