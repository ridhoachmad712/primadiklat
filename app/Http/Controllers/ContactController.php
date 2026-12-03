<?php

namespace App\Http\Controllers;

use App\Models\ContactMessage;
use Illuminate\Http\Request;

class ContactController extends Controller
{
    public function contact()
    {
        return view('contact.index');
    }

    public function storeContact(Request $request)
    {
        if (filled($request->input('website'))) {
            return back();
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150'],
            'phone' => ['nullable', 'string', 'max:20'],
            'subject' => ['required', 'string', 'max:200'],
            'message' => ['required', 'string', 'max:3000'],
        ], [], ['name' => 'nama', 'subject' => 'subjek', 'message' => 'pesan']);

        ContactMessage::create($data);

        return back()->with('success', 'Pesan Anda terkirim. Kami akan membalas secepatnya.');
    }
}
