<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class ProfileController extends Controller
{
    public function show(Request $request): View
    {
        return view('profile.show', ['user' => $request->user()]);
    }

    public function settings(): View
    {
        return view('profile.settings');
    }

    public function updatePhoto(Request $request): RedirectResponse
    {
        $request->validate([
            'photo' => [
                'required',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'extensions:jpg,jpeg,png,webp',
                'dimensions:max_width=3000,max_height=3000',
                'max:2048',
            ],
        ]);

        $user = $request->user();
        $disk = Storage::disk('local');
        $newPath = $request->file('photo')->store('profile-photos/'.$user->id, 'local');

        if (! $newPath) {
            throw new RuntimeException('No se pudo guardar la foto de perfil.');
        }

        $previousPath = $user->profile_photo_path;
        $previousDisk = Storage::disk($user->profile_photo_storage_disk ?: 'local');

        try {
            DB::transaction(function () use ($user, $newPath): void {
                $user->profile_photo_path = $newPath;
                $user->profile_photo_storage_disk = 'local';
                $user->save();
            });
        } catch (Throwable $exception) {
            $disk->delete($newPath);

            throw $exception;
        }

        if ($previousPath && $previousDisk->exists($previousPath) && ! $previousDisk->delete($previousPath)) {
            throw new RuntimeException('La foto se actualizó, pero no se pudo eliminar la imagen anterior.');
        }

        if ($user->refresh()->profile_photo_path !== $newPath) {
            throw new RuntimeException('No se pudo confirmar el cambio de la foto de perfil.');
        }

        return redirect()->route('profile.show')->with('status', 'La foto de perfil se actualizó correctamente.');
    }

    public function destroyPhoto(Request $request): RedirectResponse
    {
        $user = $request->user();
        $previousPath = $user->profile_photo_path;
        $previousDisk = Storage::disk($user->profile_photo_storage_disk ?: 'local');

        if (! $previousPath) {
            return redirect()->route('profile.show')->with('status', 'Tu cuenta no tiene una foto de perfil.');
        }

        DB::transaction(function () use ($user): void {
            $user->profile_photo_path = null;
            $user->profile_photo_storage_disk = 'local';
            $user->save();
        });

        if ($previousDisk->exists($previousPath) && ! $previousDisk->delete($previousPath)) {
            throw new RuntimeException('La foto se quitó de tu perfil, pero no se pudo eliminar el archivo.');
        }

        return redirect()->route('profile.show')->with('status', 'La foto de perfil se eliminó correctamente.');
    }

    public function photo(Request $request): BinaryFileResponse
    {
        $user = $request->user();
        $path = $user->profile_photo_path;
        $diskName = $user->profile_photo_storage_disk ?: 'local';
        $disk = Storage::disk($diskName);

        abort_unless($path && $disk->exists($path), 404);

        if ($diskName === 'onedrive_sync') {
            $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION) ?: 'jpg');
            $localPath = 'profile-photos/'.$user->id.'/migrated-'
                .hash('sha256', $path).'.'.$extension;
            $contents = $disk->get($path);
            $localDisk = Storage::disk('local');

            if ($contents !== false && $localDisk->put($localPath, $contents)) {
                $user->forceFill([
                    'profile_photo_path' => $localPath,
                    'profile_photo_storage_disk' => 'local',
                ])->save();

                $path = $localPath;
                $disk = $localDisk;
            }
        }

        return response()->file($disk->path($path), [
            'Content-Type' => $disk->mimeType($path) ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, no-cache, must-revalidate, max-age=0',
        ])->setPrivate();
    }
}
