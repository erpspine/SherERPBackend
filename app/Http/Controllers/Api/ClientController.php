<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Setting;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class ClientController extends Controller
{
    public function index(): JsonResponse
    {
        $clients = Client::query()
            ->selectRaw('clients.*, (SELECT COUNT(*) FROM quotations INNER JOIN leads ON leads.id = quotations.lead_id WHERE leads.agent_email = clients.email) AS quotations_count')
            ->latest('clients.id')
            ->get();

        return response()->json([
            'message' => 'Clients fetched successfully.',
            'clients' => $clients->map(fn(Client $client): array => $this->transform($client))->values(),
        ]);
    }

    public function exportPdf(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $query = Client::query()
            ->selectRaw('clients.*, (SELECT COUNT(*) FROM quotations INNER JOIN leads ON leads.id = quotations.lead_id WHERE leads.agent_email = clients.email) AS quotations_count')
            ->latest('clients.id');

        if ($search !== '') {
            $query->where(function ($builder) use ($search): void {
                foreach (['name', 'company', 'phone', 'email', 'address'] as $column) {
                    $builder->orWhere($column, 'like', '%' . $search . '%');
                }
            });
        }

        $rows = $query->get()->map(fn (Client $client): array => $this->transform($client))->values();

        $pdf = Pdf::loadView('clients.list-pdf', [
            'rows' => $rows,
            'company' => $this->getCompanyPayload(),
            'logoDataUri' => $this->resolveLogoDataUri(),
            'generatedAt' => now()->format('Y-m-d H:i:s'),
            'searchTerm' => $search,
        ])->setPaper('a4', 'landscape');

        return $pdf->download('clients-report.pdf');
    }

    public function show(Client $client): JsonResponse
    {
        $client = Client::query()
            ->selectRaw('clients.*, (SELECT COUNT(*) FROM quotations INNER JOIN leads ON leads.id = quotations.lead_id WHERE leads.agent_email = clients.email) AS quotations_count')
            ->findOrFail($client->id);

        return response()->json([
            'message' => 'Client fetched successfully.',
            'client' => $this->transform($client),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name'    => ['required', 'string', 'max:255'],
            'company' => ['nullable', 'string', 'max:255'],
            'phone'   => ['nullable', 'string', 'max:50'],
            'email'   => ['nullable', 'email', 'max:255', 'unique:clients,email'],
            'address' => ['nullable', 'string', 'max:500'],
        ]);

        $client = Client::create($validated);

        return response()->json([
            'message' => 'Client created successfully.',
            'client' => $this->transform($client),
        ], 201);
    }

    public function update(Request $request, Client $client): JsonResponse
    {
        $validated = $request->validate([
            'name'    => ['sometimes', 'string', 'max:255'],
            'company' => ['sometimes', 'nullable', 'string', 'max:255'],
            'phone'   => ['sometimes', 'nullable', 'string', 'max:50'],
            'email'   => ['sometimes', 'nullable', 'email', 'max:255', 'unique:clients,email,' . $client->id],
            'address' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        $client->update($validated);

        return response()->json([
            'message' => 'Client updated successfully.',
            'client' => $this->transform($client),
        ]);
    }

    public function destroy(Client $client): JsonResponse
    {
        $client->delete();

        return response()->json([
            'message' => 'Client deleted successfully.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function transform(Client $client): array
    {
        return [
            'id'              => $client->id,
            'name'            => $client->name,
            'company'         => $client->company,
            'phone'           => $client->phone,
            'email'           => $client->email,
            'address'         => $client->address,
            'totalQuotations' => (int) ($client->quotations_count ?? 0),
            'createdAt'       => $client->created_at?->toIso8601String(),
            'updatedAt'       => $client->updated_at?->toIso8601String(),
        ];
    }

    private function resolveLogoDataUri(): ?string
    {
        $logoPath = Setting::get('logo');

        if (! is_string($logoPath) || $logoPath === '' || ! Storage::disk('public')->exists($logoPath)) {
            return null;
        }

        $contents = Storage::disk('public')->get($logoPath);
        $extension = strtolower(pathinfo($logoPath, PATHINFO_EXTENSION));
        $mime = match ($extension) {
            'jpg', 'jpeg' => 'image/jpeg',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            default => 'image/png',
        };

        return 'data:' . $mime . ';base64,' . base64_encode($contents);
    }

    /** @return array<string, mixed> */
    private function getCompanyPayload(): array
    {
        return [
            'name' => Setting::get('company_name', config('app.name')),
            'email' => Setting::get('company_email'),
            'phone' => Setting::get('company_phone'),
            'address' => Setting::get('company_address'),
            'tax_registration_number' => Setting::get('tax_registration_number'),
        ];
    }
}
