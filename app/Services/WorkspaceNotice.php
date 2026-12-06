<?php

namespace App\Services;

use Illuminate\Support\Str;

final class WorkspaceNotice
{
    public static function success(string $message): void
    {
        session()->flash('workspace_notice', ['id' => (string) Str::uuid(), 'message' => $message]);
    }
}
