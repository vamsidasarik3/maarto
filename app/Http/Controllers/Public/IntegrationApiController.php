<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Services\Integrations\Firebase\FirebaseNotificationService;
use App\Services\Integrations\Google\GoogleMapsService;
use App\Services\Integrations\Google\GooglePlacesService;
use App\Services\Integrations\Storage\S3StorageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class IntegrationApiController extends Controller
{
    public function registerFcmToken(Request $request, FirebaseNotificationService $fcm): JsonResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string', 'min:10', 'max:1024'],
            'platform' => ['nullable', 'in:web,android,ios'],
            'device_name' => ['nullable', 'string', 'max:120'],
            'owner_type' => ['nullable', 'in:customer,technician'],
        ]);

        $device = $fcm->registerToken(
            $validated['token'],
            $request->user('web'),
            $validated['owner_type'] ?? 'customer',
            $validated['platform'] ?? 'web',
            $validated['device_name'] ?? null
        );

        return response()->json([
            'registered' => true,
            'device_id' => $device->id,
        ]);
    }

    public function removeFcmToken(Request $request, FirebaseNotificationService $fcm): JsonResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string', 'min:10', 'max:1024'],
        ]);

        $fcm->removeToken($validated['token']);

        return response()->json(['removed' => true]);
    }

    public function geocode(Request $request, GoogleMapsService $maps): JsonResponse
    {
        if ($request->filled('lat') && $request->filled('lng')) {
            $validated = $request->validate([
                'lat' => ['required', 'numeric', 'between:-90,90'],
                'lng' => ['required', 'numeric', 'between:-180,180'],
            ]);
            $res = $maps->reverseGeocode((float) $validated['lat'], (float) $validated['lng']);
        } else {
            $validated = $request->validate([
                'address' => ['required', 'string', 'min:3', 'max:300'],
            ]);
            $res = $maps->geocodeAddress($validated['address']);
        }

        return response()->json($res, $res['success'] ? 200 : 422);
    }

    public function placesAutocomplete(Request $request, GooglePlacesService $places): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:180'],
            'session_token' => ['nullable', 'string', 'max:100'],
        ]);

        $res = $places->autocomplete($validated['q'], 'in', $validated['session_token'] ?? null);

        return response()->json($res, $res['success'] ? 200 : 422);
    }

    public function downloadPrivateFile(Request $request, string $path, S3StorageService $storage): StreamedResponse
    {
        abort_unless($request->hasValidSignature(), 403, 'Signed URL is invalid or expired.');

        $decoded = base64_decode($path, true);
        abort_if(! $decoded || str_contains($decoded, '..'), 403, 'Invalid file path.');

        $disk = $storage->activeDisk() === 's3' ? 's3' : 'local';
        abort_unless(Storage::disk($disk)->exists($decoded), 404, 'File not found.');

        return Storage::disk($disk)->download($decoded);
    }
}
