<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\ClientContact;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ClientController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Client::with(['contacts' => fn ($q) => $q->where('is_active', true)]);

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('type')) {
            $query->where('type', $request->input('type'));
        }

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'ilike', "%{$search}%")
                    ->orWhere('legal_name', 'ilike', "%{$search}%")
                    ->orWhere('tax_id', 'ilike', "%{$search}%");
            });
        }

        $clients = $query->orderBy('name')->paginate($request->input('per_page', 15));

        return response()->json($clients);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'legal_name' => ['nullable', 'string', 'max:255'],
            'tax_id' => ['nullable', 'string', 'max:50'],
            'type' => ['required', 'in:direct,agency,other'],
            'industry' => ['nullable', 'string', 'max:100'],
            'website' => ['nullable', 'url', 'max:255'],
            'payment_terms' => ['nullable', 'in:cash,15days,30days,60days'],
            'default_discount' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'agency_commission' => ['nullable', 'numeric', 'min:0', 'max:50'],
            'notes' => ['nullable', 'string'],
            'assigned_seller_id' => ['nullable', 'uuid', 'exists:users,id'],
            // First contact (required)
            'contact_name' => ['required', 'string', 'min:2', 'max:255'],
            'contact_email' => ['nullable', 'email'],
            'contact_phone' => ['nullable', 'string', 'max:30'],
            'contact_position' => ['nullable', 'string', 'max:100'],
        ]);

        $client = DB::transaction(function () use ($validated) {
            $client = Client::create([
                'name' => $validated['name'],
                'legal_name' => $validated['legal_name'] ?? null,
                'tax_id' => $validated['tax_id'] ?? null,
                'type' => $validated['type'],
                'status' => Client::STATUS_PROSPECT,
                'industry' => $validated['industry'] ?? null,
                'website' => $validated['website'] ?? null,
                'payment_terms' => $validated['payment_terms'] ?? null,
                'default_discount' => $validated['default_discount'] ?? null,
                'agency_commission' => $validated['agency_commission'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'assigned_seller_id' => $validated['assigned_seller_id'] ?? null,
            ]);

            ClientContact::create([
                'client_id' => $client->id,
                'name' => $validated['contact_name'],
                'email' => $validated['contact_email'] ?? null,
                'phone' => $validated['contact_phone'] ?? null,
                'position' => $validated['contact_position'] ?? null,
                'is_primary' => true,
                'is_active' => true,
            ]);

            return $client;
        });

        $client->load('contacts');

        return response()->json($client, 201);
    }

    public function show(Client $client): JsonResponse
    {
        $client->load(['contacts', 'assignedSeller']);

        return response()->json($client);
    }

    public function update(Request $request, Client $client): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'min:2', 'max:255'],
            'legal_name' => ['nullable', 'string', 'max:255'],
            'tax_id' => ['nullable', 'string', 'max:50'],
            'type' => ['sometimes', 'in:direct,agency,other'],
            'status' => ['sometimes', 'in:prospect,active,inactive,deactivated'],
            'industry' => ['nullable', 'string', 'max:100'],
            'website' => ['nullable', 'url', 'max:255'],
            'payment_terms' => ['nullable', 'in:cash,15days,30days,60days'],
            'default_discount' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'agency_commission' => ['nullable', 'numeric', 'min:0', 'max:50'],
            'notes' => ['nullable', 'string'],
            'assigned_seller_id' => ['nullable', 'uuid', 'exists:users,id'],
        ]);

        $client->update($validated);
        $client->load('contacts');

        return response()->json($client);
    }
}
