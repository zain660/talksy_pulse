<?php

namespace TalksyPulse\Chat\Http\Controllers;

use Illuminate\Routing\Controller;
use Illuminate\Http\Request;

class MessengerController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        return view('messenger::messenger', compact('user'));
    }

    public function show(Request $request, $conversation)
    {
        $user = $request->user();
        return view('messenger::messenger', compact('user', 'conversation'));
    }
}
