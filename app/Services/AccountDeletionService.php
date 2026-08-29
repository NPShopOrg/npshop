<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class AccountDeletionService
{
    /**
     * Remove the user account and rows owned by the user from known local tables.
     * External cloud files are not deleted; only NPShop records and local files are removed.
     */
    public function deleteUser(User $user): void
    {
        $userId = (int) $user->id;

        $savePaths = $this->pathsFor('saves', $userId, 'path');
        $retroSavePaths = $this->pathsFor('retro_rom_saves', $userId, 'storage_path');
        $avatar = trim((string) ($user->avatar ?? ''));

        DB::transaction(function () use ($user, $userId): void {
            $this->deleteByColumn('game_share_accesses', 'share_id', $this->idsFor('game_shares', 'owner_id', $userId));
            $this->deleteByColumn('post_media', 'post_id', $this->idsFor('posts', 'user_id', $userId));
            $this->deleteByColumn('post_comments', 'post_id', $this->idsFor('posts', 'user_id', $userId));
            $this->deleteByColumn('post_comment_likes', 'post_id', $this->idsFor('posts', 'user_id', $userId));
            $this->deleteByColumn('post_likes', 'post_id', $this->idsFor('posts', 'user_id', $userId));

            foreach ($this->deletableUserColumns() as $table => $columns) {
                foreach ($columns as $column) {
                    $this->deleteByColumn($table, $column, [$userId]);
                }
            }

            $this->nullByColumn('users', 'referred_by_user_id', $userId);
            $this->nullByColumn('donations', 'referral_user_id', $userId);
            $this->nullByColumn('game_share_accesses', 'user_id', $userId);
            $this->nullByColumn('broken_reports', 'user_id', $userId);
            $this->nullByColumn('device_codes', 'user_id', $userId);
            $this->nullByColumn('device_errors', 'user_id', $userId);
            $this->nullByColumn('device_logs', 'user_id', $userId);
            $this->nullByColumn('console_states', 'user_id', $userId);
            $this->nullByColumn('download_grant_issues', 'user_id', $userId);

            if (Schema::hasTable('model_has_roles')) {
                DB::table('model_has_roles')
                    ->where('model_type', User::class)
                    ->where('model_id', $userId)
                    ->delete();
            }

            if (Schema::hasTable('model_has_permissions')) {
                DB::table('model_has_permissions')
                    ->where('model_type', User::class)
                    ->where('model_id', $userId)
                    ->delete();
            }

            if (Schema::hasTable('personal_access_tokens')) {
                DB::table('personal_access_tokens')
                    ->where('tokenable_type', User::class)
                    ->where('tokenable_id', $userId)
                    ->delete();
            }

            if (Schema::hasTable('sessions') && Schema::hasColumn('sessions', 'user_id')) {
                DB::table('sessions')->where('user_id', $userId)->delete();
            }

            $user->forceDelete();
        });

        $this->deleteFiles($savePaths);
        $this->deleteFiles($retroSavePaths);

        if ($avatar !== '' && $avatar !== 'avatar.png') {
            Storage::disk('public')->delete('upload/profile/' . $avatar);
        }
    }

    private function deletableUserColumns(): array
    {
        return [
            'account_deletion_tokens' => ['user_id'],
            'admin_action_logs' => ['user_id'],
            'affiliate_clicks' => ['user_id'],
            'bandwidth_credits' => ['user_id'],
            'broken_report_attachments' => ['user_id'],
            'cheat_validations' => ['user_id'],
            'cheats' => ['created_by'],
            'console_states' => ['user_id'],
            'device_codes' => ['user_id'],
            'device_errors' => ['user_id'],
            'device_logs' => ['user_id'],
            'direct_messages' => ['sender_id', 'recipient_id', 'user_id'],
            'donations' => ['user_id'],
            'download_grants' => ['user_id'],
            'download_grant_issues' => ['user_id'],
            'game_folders' => ['user_id'],
            'game_library_games' => ['user_id'],
            'game_requests' => ['user_id'],
            'game_share_accesses' => ['user_id'],
            'game_shares' => ['owner_id'],
            'games' => ['user_id'],
            'hb_app_beta_accesses' => ['user_id', 'created_by'],
            'ldn_relay_assignments' => ['user_id', 'created_by'],
            'login_details' => ['user_id', 'created_by'],
            'marketplace_watches' => ['user_id'],
            'post_comment_likes' => ['user_id'],
            'post_comments' => ['user_id'],
            'post_likes' => ['user_id'],
            'post_media' => ['user_id'],
            'posts' => ['user_id'],
            'push_subscriptions' => ['user_id'],
            'retro_rom_saves' => ['user_id'],
            'save_verification_items' => ['user_id'],
            'saves' => ['user_id'],
            'support_ticket_messages' => ['user_id'],
            'support_tickets' => ['user_id'],
            'tinfoil_users' => ['user_id'],
            'translations' => ['created_by'],
            'usage_windows' => ['user_id'],
            'user_announcement_reads' => ['user_id'],
            'user_badges' => ['user_id'],
            'user_blocks' => ['user_id', 'blocked_user_id'],
            'user_follows' => ['user_id', 'follower_id'],
            'user_follow_preferences' => ['follower_id', 'followed_user_id'],
            'user_library_games' => ['user_id'],
            'user_mutes' => ['user_id', 'muted_user_id'],
            'user_post_views' => ['user_id'],
            'user_push_notifications' => ['user_id', 'created_by'],
            'user_save_sanitize_overrides' => ['user_id'],
            'user_titles' => ['user_id'],
        ];
    }

    private function idsFor(string $table, string $column, int $value): array
    {
        if (!Schema::hasTable($table) || !Schema::hasColumn($table, 'id') || !Schema::hasColumn($table, $column)) {
            return [];
        }

        return DB::table($table)->where($column, $value)->pluck('id')->all();
    }

    private function pathsFor(string $table, int $userId, string $column): array
    {
        if (!Schema::hasTable($table) || !Schema::hasColumn($table, 'user_id') || !Schema::hasColumn($table, $column)) {
            return [];
        }

        return DB::table($table)
            ->where('user_id', $userId)
            ->pluck($column)
            ->filter()
            ->map(fn ($path) => (string) $path)
            ->all();
    }

    private function deleteByColumn(string $table, string $column, array $values): void
    {
        $values = array_values(array_filter($values, fn ($value) => $value !== null && $value !== ''));
        if ($values === [] || !Schema::hasTable($table) || !Schema::hasColumn($table, $column)) {
            return;
        }

        DB::table($table)->whereIn($column, $values)->delete();
    }

    private function nullByColumn(string $table, string $column, int $userId): void
    {
        if (!Schema::hasTable($table) || !Schema::hasColumn($table, $column)) {
            return;
        }

        DB::table($table)->where($column, $userId)->update([$column => null]);
    }

    private function deleteFiles(array $paths): void
    {
        foreach ($paths as $path) {
            $path = trim((string) $path);
            if ($path === '') {
                continue;
            }

            Storage::disk('saves')->delete($path);
            Storage::disk('public')->delete($path);
            Storage::delete($path);
        }
    }
}
