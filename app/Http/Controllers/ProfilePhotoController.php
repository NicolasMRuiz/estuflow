<?php

namespace App\Http\Controllers;

use App\Account\ProfilePhotos;
use App\Http\Requests\ProfilePhotoRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class ProfilePhotoController extends Controller
{
    public function show(Request $request): Response
    {
        $path = $request->user()->profile_photo_path;
        abort_unless(is_string($path) && Storage::disk('local')->exists($path), 404);

        return response(Storage::disk('local')->get($path), 200, [
            'Content-Type' => 'image/jpeg',
            'Content-Disposition' => 'inline; filename="perfil.jpg"',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function store(ProfilePhotoRequest $request, ProfilePhotos $photos): RedirectResponse
    {
        $photo = $request->file('photo');
        abort_unless($photo instanceof UploadedFile, 422);
        $photos->replace($request->user(), $photo);

        return to_route('profile.index')->with('status', 'Guardamos tu foto de perfil.');
    }

    public function destroy(Request $request, ProfilePhotos $photos): RedirectResponse
    {
        $photos->remove($request->user());

        return to_route('profile.index')->with('status', 'Quitaste tu foto. Volvimos a mostrar tu inicial.');
    }
}
