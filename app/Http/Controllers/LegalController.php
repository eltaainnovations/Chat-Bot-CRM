<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class LegalController extends Controller
{
//     public function privacy()
//     {
//         return view('legal.privacy');
//     }

//     public function terms()
//     {
//         return view('legal.terms');
//     }
public function privacy()
{
    return response()
        ->view('legal.privacy')
        ->header('Cache-Control', 'public, max-age=86400')
        ->header('X-Frame-Options', 'SAMEORIGIN');
}

public function terms()
{
    return response()
        ->view('legal.terms')
        ->header('Cache-Control', 'public, max-age=86400')
        ->header('X-Frame-Options', 'SAMEORIGIN');
}
}
