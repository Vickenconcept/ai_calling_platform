<?php

namespace App\Http\Controllers\Admin;

use App\Calling\Admin\Guide;
use App\Calling\Admin\LaunchChecks;
use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

/** How the app works, and whether this server is ready for customers. */
class GuideController extends Controller
{
    public function __invoke(Guide $guide, LaunchChecks $checks): Response
    {
        return Inertia::render('admin/Guide', ['chapters' => $guide->chapters(), 'checks' => $checks->all()]);
    }
}
