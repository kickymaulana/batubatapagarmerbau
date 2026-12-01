<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Layanan;
use App\Models\Permohonan;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class WargaController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'device_name' => ['required', 'string', 'max:100'],
        ]);

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
        ]);

        return response()->json([
            'user' => $user,
            'token' => $user->createToken($data['device_name'], ['warga'])->plainTextToken,
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['required', 'string', 'max:100'],
        ]);

        $user = User::where('email', $data['email'])->first();
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => ['Email atau password salah.']]);
        }

        return response()->json([
            'user' => $user,
            'token' => $user->createToken($data['device_name'], ['warga'])->plainTextToken,
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Berhasil logout.']);
    }

    public function layanan(): JsonResponse
    {
        return response()->json(Layanan::with('syarats:id,layanan_id,nama_syarat')->get());
    }

    public function permohonan(Request $request): JsonResponse
    {
        $items = Permohonan::where('user_id', $request->user()->id)
            ->with(['layanan', 'details.syarat'])
            ->latest()
            ->paginate(15);

        return response()->json($items);
    }

    public function show(Permohonan $permohonan, Request $request): JsonResponse
    {
        abort_unless($permohonan->user_id === $request->user()->id, 404);

        return response()->json($permohonan->load(['layanan', 'details.syarat']));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'layanan_id' => ['required', 'integer', 'exists:layanans,id'],
            'syarat_files' => ['required', 'array', 'min:1'],
            'syarat_files.*' => ['required', 'image', 'max:2048'],
        ]);

        $layanan = Layanan::with('syarats')->findOrFail($validated['layanan_id']);
        $requiredIds = $layanan->syarats->pluck('id')->map(fn ($id) => (string) $id)->sort()->values();
        $providedIds = collect(array_keys($request->file('syarat_files', [])))
            ->map(fn ($id) => (string) $id)->sort()->values();

        if ($requiredIds->isEmpty() || $requiredIds->all() !== $providedIds->all()) {
            throw ValidationException::withMessages([
                'syarat_files' => ['Unggah tepat satu foto untuk setiap syarat layanan yang dipilih.'],
            ]);
        }

        $paths = [];
        try {
            $permohonan = DB::transaction(function () use ($request, $layanan, &$paths) {
                $item = Permohonan::create([
                    'user_id' => $request->user()->id,
                    'layanan_id' => $layanan->id,
                    'status' => 'pending',
                ]);

                foreach ($request->file('syarat_files') as $syaratId => $file) {
                    $path = $file->store('warga-syarat', 'local');
                    $paths[] = $path;
                    $item->details()->create([
                        'syarat_id' => $syaratId,
                        'file_foto_syarat' => $path,
                    ]);
                }

                return $item;
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($paths);
            throw $exception;
        }

        return response()->json($permohonan->load(['layanan', 'details.syarat']), 201);
    }

    public function dokumen(Permohonan $permohonan, int $detail, Request $request): BinaryFileResponse
    {
        abort_unless($permohonan->user_id === $request->user()->id, 404);

        $item = $permohonan->details()->findOrFail($detail);
        $storedPath = $item->file_foto_syarat;
        $path = ltrim(str_replace('/storage/', '', $storedPath), '/');
        $disk = Storage::disk('local')->exists($path) ? 'local' : 'public';

        abort_unless(Storage::disk($disk)->exists($path), 404);

        return response()->download(Storage::disk($disk)->path($path), 'dokumen-syarat-'.$item->syarat_id, [
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function hasil(Permohonan $permohonan, Request $request): BinaryFileResponse
    {
        abort_unless($permohonan->user_id === $request->user()->id, 404);
        abort_unless($permohonan->status === 'selesai' && $permohonan->file_hasil_pdf, 404);

        $path = ltrim(str_replace('/storage/', '', $permohonan->file_hasil_pdf), '/');
        $privatePath = Storage::disk('local')->exists($path)
            ? $path
            : 'hasil-siak-pdf/'.basename($path);
        $disk = Storage::disk('local')->exists($privatePath) ? 'local' : 'public';

        abort_unless(Storage::disk($disk)->exists($privatePath), 404);

        return response()->download(Storage::disk($disk)->path($privatePath), 'hasil-permohonan-'.$permohonan->id.'.pdf', [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
