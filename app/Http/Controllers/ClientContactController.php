<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\ClientContact;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ClientContactController extends Controller
{
    public function store(Request $request, Client $client): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'email' => ['nullable', 'email'],
            'phone' => ['nullable', 'string', 'max:30'],
            'position' => ['nullable', 'string', 'max:100'],
            'is_primary' => ['boolean'],
        ]);

        if ($validated['is_primary'] ?? false) {
            $client->contacts()->update(['is_primary' => false]);
        }

        $contact = $client->contacts()->create(array_merge($validated, [
            'is_active' => true,
            'is_primary' => $validated['is_primary'] ?? false,
        ]));

        return response()->json($contact, 201);
    }

    public function update(Request $request, Client $client, ClientContact $contact): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'min:2', 'max:255'],
            'email' => ['nullable', 'email'],
            'phone' => ['nullable', 'string', 'max:30'],
            'position' => ['nullable', 'string', 'max:100'],
            'is_primary' => ['boolean'],
        ]);

        if ($validated['is_primary'] ?? false) {
            $client->contacts()->where('id', '!=', $contact->id)->update(['is_primary' => false]);
        }

        $contact->update($validated);

        return response()->json($contact);
    }

    public function destroy(Client $client, ClientContact $contact): JsonResponse
    {
        $activeCount = $client->contacts()->where('is_active', true)->count();

        if ($activeCount <= 1) {
            return response()->json([
                'message' => 'El cliente debe tener al menos un contacto activo.',
            ], 422);
        }

        $contact->update(['is_active' => false]);

        if ($contact->is_primary) {
            $client->contacts()->where('is_active', true)->where('id', '!=', $contact->id)
                ->first()?->update(['is_primary' => true]);
        }

        return response()->json(null, 204);
    }
}
