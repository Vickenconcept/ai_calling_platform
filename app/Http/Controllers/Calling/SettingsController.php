<?php

namespace App\Http\Controllers\Calling;

use App\Calling\Support\WorkspaceSettings;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class SettingsController extends Controller
{
    public function update(Request $request, WorkspaceSettings $settings)
    {
        $settings->update($request->attributes->get('team')->id, $request->validate(WorkspaceSettings::rules()));

        return back()->with('success', 'Settings saved.');
    }
}
