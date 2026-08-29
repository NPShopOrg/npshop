<?php

namespace App\Http\Controllers;

use App\Models\User;

class FtpController extends Controller
{
    private const COMMUNITY_EXPORT_MESSAGE = 'Provisionamento FTP da operacao privada foi removido do export comunitario de 29 de agosto de 2026.';

    public function createFtpForExistingUsers()
    {
        abort(410, self::COMMUNITY_EXPORT_MESSAGE);
    }

    public function createFtpAccount(User $user)
    {
        abort(410, self::COMMUNITY_EXPORT_MESSAGE);
    }
}
