<?php

namespace App\Observers;

use App\Models\Post;
use App\Jobs\SendDiscordAnnouncementJob;

class PostObserver
{
    /**
     * Dispara quando cria
     */
    public function created(Post $post): void
    {
        if ($this->shouldSendToDiscord($post)) {
            SendDiscordAnnouncementJob::dispatch($post)->afterCommit();
        }

        // Registra o post no feed de atividade do hub.
        app(\App\Services\Social\ActivityRecorder::class)->recordPost($post);
    }

    /**
     * Dispara quando atualiza (ex: virou anúncio depois)
     */
    public function updated(Post $post): void
    {
        // Só dispara se virou anúncio agora
        if (
            ($post->wasChanged('is_announcement') || $post->wasChanged('is_admin_broadcast'))
            && $this->shouldSendToDiscord($post)
        ) {
            SendDiscordAnnouncementJob::dispatch($post)->afterCommit();
        }
    }

    /**
     * Regra central (evita duplicação e lixo)
     */
    private function shouldSendToDiscord(Post $post): bool
    {
        // Só anúncios
        if (!$post->is_announcement && !$post->is_admin_broadcast) {
            return false;
        }

        // Evita rascunho / não público (se aplicável no seu modelo)
        if (property_exists($post, 'is_public') && !$post->is_public) {
            return false;
        }

        // Segurança extra: precisa ter título
        if (empty($post->title)) {
            return false;
        }

        return true;
    }
}
