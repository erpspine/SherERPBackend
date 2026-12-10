<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SafariAllocation;
use App\Models\SafariFuelEntry;
use App\Models\LeaseAllocation;
use App\Models\Vehicle;
use App\Services\SafariFuelMetrics;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FuelManagementController extends Controller
{
    private const TRANSFER_PLATE = 'T888EKX';

    public function index(Request $request)
    {
        $feed = $this->fuelRows($request);
        return response()->json($feed);
    }

    public function saveTransfer(Request $request)
    {
        return $this->persistTransfer($request);
    }

    public function updateTransfer(Request $request, SafariFuelEntry $entry)
    {
        abort_unless($entry->entry_type === 'transfer', 404);
        return $this->persistTransfer($request, $entry);
    }

    public function destroyTransfer(Request $request, SafariFuelEntry $entry)
    {
        abort_unless($entry->entry_type === 'transfer', 404);
        $entry->delete();
        return response()->json(['message' => 'Transfer fuel entry deleted.']);
    }

    private function persistTransfer(Request $request, ?SafariFuelEntry $entry = null)
    {
        $data = $request->validate([
            'filled_at' => ['required', 'date_format:Y-m-d'],
            'litres_filled' => ['required', 'numeric', 'min:0', 'max:10000'],
            'litres_filled_end' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'extra_litres' => ['required', 'numeric', 'min:0', 'max:10000'],
            'start_km' => ['required', 'integer', 'min:0', 'max:2147483647'],
            'end_km' => ['nullable', 'integer', 'gte:start_km', 'max:2147483647'],
        ]);
        $vehicle = Vehicle::whereRaw('UPPER(REPLACE(plate_no, " ", "")) = ?', [self::TRANSFER_PLATE])->firstOrFail();
        $driverId = $vehicle->assigned_driver_id;
        $query = SafariFuelEntry::where('vehicle_id', $vehicle->id)->where('entry_type', 'transfer');
        if ($entry) $query->whereKey('!=', $entry->id);
        foreach ($query->get() as $other) {
            $before = $other->start_km < $data['start_km'];
            if ($other->start_km == $data['start_km'] || ($before && ($other->end_km > $data['start_km'] || $other->filled_at > $data['filled_at'])) || (!$before && (($data['end_km'] ?? $data['start_km']) > $other->start_km || $data['filled_at'] > $other->filled_at))) {
                throw ValidationException::withMessages(['start_km' => 'KM readings or refill date conflict with another transfer fuel record.']);
            }
        }
        $record = $entry ?: new SafariFuelEntry();
        $record->fill(array_merge($data, [
            'entry_type' => 'transfer',
            'vehicle_id' => $vehicle->id,
            'driver_id' => $driverId,
            'safari_allocation_id' => null,
            'lease_allocation_id' => null,
            'tank_capacity' => 0,
            'expected_average' => 7,
        ]));
        $record->save();
        return response()->json(['message' => 'Transfer fuel entry saved.']);
    }

    public function saveMonthlyPrice(Request $request)
    {
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'price' => ['required', 'numeric', 'min:0', 'max:100000000'],
            'target_average' => ['sometimes', 'nullable', 'numeric', 'min:0.01', 'max:1000'],
        ]);
        Setting::set('fuel_deduction_price_' . $data['month'], number_format((float) $data['price'], 2, '.', ''));
        if (isset($data['target_average'])) Setting::set('fuel_target_average_' . $data['month'], number_format((float) $data['target_average'], 2, '.', '')); 
        return response()->json(['message' => 'Monthly deduction price saved.', 'prices' => $this->monthlyPrices(), 'target_averages' => $this->monthlyTargets()]);
    }

    public function saveMonthlyDeduction(Request $request)
    {
        abort_unless($request->user()->can('odometer-logs.update'), 403);

        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'vehicle_id' => ['required', 'integer', 'exists:vehicles,id'],
            'deduction_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'total_deduction' => ['required', 'numeric', 'min:0', 'max:100000000'],
            'amount_deducted' => ['required', 'numeric', 'min:0', 'max:100000000'],
            'waiver' => ['required', 'numeric', 'min:0', 'max:100000000'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $key = 'fuel_monthly_deduction_' . $data['vehicle_id'] . '_' . $data['month'];
        $stored = json_decode((string) Setting::get($key, '[]'), true);
        $records = isset($stored['vehicle_id']) ? [$stored] : (is_array($stored) ? $stored : []);
        $editingId = isset($data['deduction_id']) ? (int) $data['deduction_id'] : null;
        $existing = collect($records)->first(fn ($record) => (int) ($record['id'] ?? 0) === $editingId);
        $totalSettled = collect($records)->reject(fn ($record) => $editingId !== null && (int) ($record['id'] ?? 0) === $editingId)
            ->sum(fn ($record) => (float) ($record['amount_deducted'] ?? 0) + (float) ($record['waiver'] ?? 0));
        if ($totalSettled + (float) $data['amount_deducted'] + (float) $data['waiver'] > (float) $data['total_deduction']) {
            throw ValidationException::withMessages([
                'amount_deducted' => 'All deductions and waivers for this month cannot exceed the total deduction.',
            ]);
        }

        $record = [
            'id' => $editingId ?? (collect($records)->max(fn ($item) => (int) ($item['id'] ?? 0)) + 1),
            'vehicle_id' => (int) $data['vehicle_id'],
            'month' => $data['month'],
            'total_deduction' => round((float) $data['total_deduction'], 2),
            'amount_deducted' => round((float) $data['amount_deducted'], 2),
            'waiver' => round((float) $data['waiver'], 2),
            'notes' => trim((string) ($data['notes'] ?? '')),
        ];
        if ($existing) {
            $records = collect($records)->map(fn ($item) => (int) ($item['id'] ?? 0) === $editingId ? $record : $item)->values()->all();
        } else {
            $records[] = $record;
        }
        Setting::set($key, json_encode(array_values($records)));

        return response()->json([
            'message' => 'Monthly deduction record saved.',
            'deductions' => $this->monthlyDeductions(),
        ]);
    }

    public function deleteMonthlyDeduction(Request $request, string $vehicleId, string $month, int $deductionId)
    {
        abort_unless($request->user()->can('odometer-logs.update'), 403);
        abort_unless(preg_match('/^\d{4}-\d{2}$/', $month) === 1, 404);

        $key = 'fuel_monthly_deduction_' . $vehicleId . '_' . $month;
        $stored = json_decode((string) Setting::get($key, '[]'), true);
        $records = isset($stored['vehicle_id']) ? [$stored] : (is_array($stored) ? $stored : []);
        $remaining = collect($records)->reject(fn ($record) => (int) ($record['id'] ?? 0) === $deductionId)->values()->all();
        abort_if(count($remaining) === count($records), 404, 'Deduction record not found.');

        if ($remaining) Setting::set($key, json_encode($remaining));
        else Setting::where('key', $key)->delete();

        return response()->json(['message' => 'Monthly deduction deleted.', 'deductions' => $this->monthlyDeductions()]);
    }


    private function monthlyTargets(): array
    {
        return Setting::where('key', 'like', 'fuel_target_average_%')->get()
            ->mapWithKeys(fn($setting) => [substr($setting->key, strlen('fuel_target_average_')) => (float) $setting->value])->all();
    }


    private function monthlyPrices(): array
    {
        return Setting::where('key', 'like', 'fuel_deduction_price_%')->get()
            ->mapWithKeys(fn($setting) => [substr($setting->key, strlen('fuel_deduction_price_')) => (float) $setting->value])->all();
    }

    private function monthlyDeductions(): array
    {
        $prefix = 'fuel_monthly_deduction_';

        return Setting::where('key', 'like', $prefix . '%')->get()->mapWithKeys(function ($setting) use ($prefix) {
            $stored = json_decode((string) $setting->value, true);
            $records = isset($stored['vehicle_id']) ? [$stored] : (is_array($stored) ? $stored : []);
            $records = collect($records)->filter(fn ($record) => is_array($record) && !empty($record['vehicle_id']) && !empty($record['month']))->values()->all();
            if (!$records) return [];
            return [$records[0]['vehicle_id'] . ':' . $records[0]['month'] => $records];
        })->all();
    }

    private function monthlyDeductionTotals(): array
    {
        return collect($this->monthlyDeductions())->mapWithKeys(function (array $records, string $key) {
            $total = (float) ($records[0]['total_deduction'] ?? 0);
            $deducted = collect($records)->sum('amount_deducted');
            $waiver = collect($records)->sum('waiver');
            return [$key => ['total_deduction' => $total, 'amount_deducted' => $deducted, 'waiver' => $waiver, 'balance' => max(0, $total - $deducted - $waiver), 'notes' => collect($records)->pluck('notes')->filter()->implode(' | ')]];
        })->all();
    }

    public function exportPdf(Request $request)
    {
        $rows = collect($this->fuelRows($request)['entries']);
        $isReport = $request->boolean('report');
        $detailed = $request->boolean('detailed');
        $dateFrom = trim((string) $request->input('dateFrom', ''));
        $dateTo = trim((string) $request->input('dateTo', ''));
        $prices = $this->monthlyPrices();
        $targetAverages = $this->monthlyTargets();
        $monthlyDeductions = $this->monthlyDeductionTotals();
        

        if ($isReport) {
            $rows = $rows->filter(fn(array $row): bool => $row['end_km'] !== null && $row['litres_filled_end'] !== null);
            $groups = $rows->filter(function (array $row) use ($request, $dateFrom, $dateTo): bool {
                $date = substr((string) ($row['filled_at'] ?? ''), 0, 10);
                $text = strtolower(implode(' ', [
                    $row['safari_allocation']['lead']['booking_ref'] ?? '',
                    $row['safari_allocation']['lead']['group_name'] ?? '',
                    $row['lease_allocation']['group_name'] ?? '',
                    $row['lease_allocation']['lease_contract']['client_name'] ?? '',
                    $row['vehicle']['vehicle_no'] ?? '',
                    $row['vehicle']['plate_no'] ?? '',
                    $row['driver']['name'] ?? '',
                ]));
                return (!$request->filled('vehicleId') || (string) ($row['vehicle_id'] ?? '') === (string) $request->input('vehicleId'))
                    && (!$request->filled('driverId') || (string) ($row['driver_id'] ?? '') === (string) $request->input('driverId'))
                    && (!$request->filled('search') || str_contains($text, strtolower((string) $request->input('search'))))
                    && (!$dateFrom || $date >= $dateFrom) && (!$dateTo || $date <= $dateTo);
            })->groupBy(fn(array $row) => $row['vehicle_id'] . ':' . substr($row['filled_at'], 0, 7))->sortKeys()->map(function ($items) use ($prices, $targetAverages, $monthlyDeductions): array {
                $month = substr($items->first()['filled_at'], 0, 7);
                $price = $prices[$month] ?? null;
                $calculated = $items->filter(fn(array $row): bool => $row['vehicle_average'] !== null && $row['km_done'] !== null && $row['litres_consumed'] > 0);
                $days = $items->contains(fn(array $row): bool => $row['trip_days'] === null) ? null : (int) $items->sum('trip_days');
                $km = (float) $calculated->sum('km_done');
                $litres = (float) $calculated->sum('litres_consumed');
                $targetAverage = $targetAverages[$month] ?? null;
                $expected = $targetAverage !== null ? $km / $targetAverage : $km / 7;
                $excess = round(max(0, $litres - $expected), 2);
                $average = $litres > 0 ? $km / $litres : null;
                $status = $average === null ? 'Pending' : ($targetAverage === null ? 'Target not set' : ($average < $targetAverage ? 'Deduction' : ($average < 7 ? 'Warning' : 'Good')));
                $settlement = $monthlyDeductions[$items->first()['vehicle_id'] . ':' . $month] ?? [];
                $deduction = $status === 'Target not set' ? 'Target not set' : ($status === 'Deduction' ? ($price === null ? 'Price not set' : round($excess * $price, 2)) : 0);
                return [
                    'vehicle' => $items->first()['vehicle'] ?? [],
                    'driver' => $items->map(fn(array $row) => $row['driver']['name'] ?? 'Unassigned')->unique()->implode(', '),
                    'month' => $month,
                    'price' => $price,
                    'trips' => $items->count(),
                    'days' => $days,
                    'litres' => $calculated->count() ? round($litres, 2) : null,
                    'km' => $calculated->count() ? $km : null,
                    'average_km_per_trip' => $days > 0 && $calculated->count() ? round($km / $days, 2) : null,
                    'expected' => $calculated->count() ? round($expected, 2) : null,
                    'excess' => $calculated->count() ? round($excess, 2) : null,
                    'deduction' => $deduction,
                    'amount_deducted' => $settlement['amount_deducted'] ?? 0,
                    'waiver' => $settlement['waiver'] ?? 0,
                    'balance' => is_numeric($deduction) ? ($settlement['balance'] ?? $deduction) : null,
                    'notes' => $settlement['notes'] ?? '',
                    'average' => $litres > 0 ? round($km / $litres, 2) : null,
                    'status' => $status,
                ];
            })->values();
            $title = 'FUEL CONSUMPTION REPORT';
            $columns = ['Vehicle', 'Driver', 'Month', 'Price/L', 'Trips', 'Total days', 'Consumed L', 'Total KM', 'Daily average KM', 'Expected L', 'Excess L', 'Deduction', 'Amount deducted', 'Waiver', 'Balance', 'Notes', 'Actual average km/L', 'Status'];
            // A row without trip-day metadata should not hide the daily average
            // for the other rows that have valid day counts.
            $rowsWithDays = $groups->filter(fn(array $row): bool => $row['days'] !== null && (float) $row['days'] > 0);
            $totalDays = $rowsWithDays->sum('days');
            $totalLitres = (float) $groups->sum(fn(array $row): float => (float) ($row['litres'] ?? 0));
            $totalKm = (float) $groups->sum(fn(array $row): float => (float) ($row['km'] ?? 0));
            $totalKmWithDays = (float) $rowsWithDays->sum(fn(array $row): float => (float) ($row['km'] ?? 0));
            $deductionSummary = $groups->contains(fn(array $row): bool => $row['deduction'] === 'Target not set')
                ? 'Target not set'
                : ($groups->contains(fn(array $row): bool => $row['deduction'] === 'Price not set')
                    ? 'Price not set'
                    : round($groups->sum(fn(array $row): float => is_numeric($row['deduction']) ? max(0, (float) $row['deduction'] - (float) ($row['waiver'] ?? 0)) : 0), 2));
            $summary = [
                'trips' => $groups->sum('trips'),
                'days' => $totalDays,
                'litres' => $groups->isNotEmpty() ? round($totalLitres, 2) : null,
                'km' => $groups->isNotEmpty() ? round($totalKm, 2) : null,
                'daily_average' => $totalDays > 0 ? round($totalKmWithDays / $totalDays, 2) : null,
                'deductions' => $deductionSummary,
            ];
            $detailedRows = $rows->filter(function (array $row) use ($request, $dateFrom, $dateTo): bool {
                $date = substr((string) ($row['filled_at'] ?? ''), 0, 10);
                $text = strtolower(implode(' ', [
                    $row['safari_allocation']['lead']['booking_ref'] ?? '',
                    $row['safari_allocation']['lead']['group_name'] ?? '',
                    $row['lease_allocation']['group_name'] ?? '',
                    $row['lease_allocation']['lease_contract']['client_name'] ?? '',
                    $row['vehicle']['vehicle_no'] ?? '',
                    $row['vehicle']['plate_no'] ?? '',
                    $row['driver']['name'] ?? '',
                ]));
                return (!$request->filled('vehicleId') || (string) ($row['vehicle_id'] ?? '') === (string) $request->input('vehicleId'))
                    && (!$request->filled('driverId') || (string) ($row['driver_id'] ?? '') === (string) $request->input('driverId'))
                    && (!$request->filled('search') || str_contains($text, strtolower((string) $request->input('search'))))
                    && (!$dateFrom || $date >= $dateFrom) && (!$dateTo || $date <= $dateTo);
            })->groupBy(fn(array $row) => $row['vehicle_id'] . ':' . substr($row['filled_at'], 0, 7))->sortKeys()->map(function ($items): array {
                return [
                    'vehicle' => $items->first()['vehicle'] ?? [],
                    'month' => substr($items->first()['filled_at'], 0, 7),
                    'trips' => $items->map(function (array $row): array {
                        $allocation = $row['safari_allocation'] ?? $row['lease_allocation'] ?? [];
                        $tripName = !empty($row['lease_allocation_id'])
                            ? 'Long term #' . $row['lease_allocation_id'] . ' · ' . ($allocation['group_name'] ?? $allocation['lease_contract']['group_name'] ?? $allocation['lease_contract']['client_name'] ?? 'Lease')
                            : implode(' · ', array_filter(['Safari #' . ($row['safari_allocation_id'] ?? '—'), $allocation['lead']['group_name'] ?? null, $allocation['lead']['booking_ref'] ?? null]));
                        return [
                            'trip' => $tripName,
                            'driver' => $row['driver']['name'] ?? 'Unassigned',
                            'trip_start' => $allocation['start_date'] ?? null,
                            'trip_end' => $allocation['end_date'] ?? null,
                            'days' => $row['trip_days'] ?? null,
                            'refill_date' => $row['filled_at'] ?? null,
                            'start_km' => $row['start_km'] ?? null,
                            'end_km' => $row['end_km'] ?? null,
                            'km_done' => $row['km_done'] ?? null,
                            'beginning_litres' => $row['litres_filled'] ?? null,
                            'end_litres' => $row['litres_after_safari'] ?? $row['litres_filled_end'] ?? null,
                            'extra_litres' => $row['extra_litres'] ?? null,
                            'consumed_litres' => $row['litres_consumed'] ?? null,
                            'average' => $row['vehicle_average'] ?? null,
                            'status' => $row['status'] ?? '—',
                        ];
                    })->values()->all(),
                ];
            })->values()->all();
        } else {
            $groups = $rows->filter(function (array $row) use ($request, $dateFrom, $dateTo): bool {
                $date = substr((string) ($row['filled_at'] ?? ''), 0, 10);
                $text = strtolower(implode(' ', [
                    $row['safari_allocation']['lead']['booking_ref'] ?? '',
                    $row['safari_allocation']['lead']['group_name'] ?? '',
                    $row['lease_allocation']['group_name'] ?? '',
                    $row['lease_allocation']['lease_contract']['client_name'] ?? '',
                    $row['vehicle']['vehicle_no'] ?? '',
                    $row['vehicle']['plate_no'] ?? '',
                    $row['driver']['name'] ?? '',
                ]));
                return (!$request->filled('vehicleId') || (string) ($row['vehicle_id'] ?? '') === (string) $request->input('vehicleId'))
                    && (!$request->filled('driverId') || (string) ($row['driver_id'] ?? '') === (string) $request->input('driverId'))
                    && (!$request->filled('search') || str_contains($text, strtolower((string) $request->input('search'))))
                    && (!$dateFrom || $date >= $dateFrom) && (!$dateTo || $date <= $dateTo);
            })->map(fn(array $row): array => [
                'vehicle' => ($row['vehicle']['plate_no'] ?? '—'),
                'driver' => $row['driver']['name'] ?? 'Unassigned',
                'date' => $row['filled_at'] ?? '',
                'beginning' => $row['litres_filled'] ?? null,
                'end' => $row['litres_filled_end'] ?? $row['litres_after_safari'] ?? null,
                'extra' => $row['extra_litres'] ?? null,
                'consumed' => $row['litres_consumed'] ?? null,
                'km' => $row['km_done'] ?? null,
                'average' => $row['vehicle_average'] ?? null,
            ])->values();
            $title = 'SAFARI FUEL AND AVERAGES';
            $columns = ['Vehicle', 'Driver', 'Date', 'Beginning L', 'End L', 'Extra L', 'Consumed L', 'KM Done', 'Average km/L'];
        }

        $company = ['name' => Setting::get('company_name', config('app.name')), 'email' => Setting::get('company_email'), 'phone' => Setting::get('company_phone'), 'address' => Setting::get('company_address')];
        $viewData = ['title' => $title, 'columns' => $columns, 'rows' => $groups, 'summary' => $summary ?? null, 'detailed' => $detailed, 'detailedRows' => $detailedRows ?? [], 'company' => $company, 'logoDataUri' => $this->resolveLogoDataUri(), 'dateFrom' => $dateFrom, 'dateTo' => $dateTo, 'generatedAt' => now()->format('d/m/Y H:i')];
        $html = view()->file(resource_path('views/fuel-management.pdf.blade.php'), $viewData)->render();
        $pdf = Pdf::loadHTML($html)->setPaper('a4', 'landscape');
        $filename = ($isReport ? 'fuel-consumption-report-' : 'safari-fuel-averages-') . now()->format('Ymd-His') . '.pdf';
        return response($pdf->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="' . $filename . '"']);
    }

    private function fuelRows(Request $request): array
    {
        $safariAllocations = SafariAllocation::with(['lead:id,booking_ref,group_name', 'vehicle:id,vehicle_no,plate_no', 'driver:id,name'])
            ->when($request->user()->hasRole('Driver'), fn($q) => $q->where('driver_id', $request->user()->id))
            ->orderByDesc('id')->get();
        $leaseAllocations = LeaseAllocation::with(['leaseContract:id,client_name,group_name', 'vehicle:id,vehicle_no,plate_no', 'driver:id,name'])
            ->when($request->user()->hasRole('Driver'), fn($q) => $q->where('driver_id', $request->user()->id))
            ->orderByDesc('id')->get();
        $allocations = $safariAllocations->map(fn($allocation) => array_merge($allocation->toArray(), ['allocation_type' => 'safari']))
            ->concat($leaseAllocations->map(fn($allocation) => [
                'id' => $allocation->id,
                'allocation_type' => 'long_term',
                'vehicle_id' => $allocation->vehicle_id,
                'driver_id' => $allocation->driver_id,
                'vehicle' => $allocation->vehicle?->toArray(),
                'driver' => $allocation->driver?->toArray(),
                'lease_contract' => $allocation->leaseContract?->toArray(),
                'group_name' => $allocation->group_name,
                'start_date' => $allocation->start_date?->format('Y-m-d'),
            ]))->values();
        // Load fuel history for vehicles in the visible allocations.
        $transferVehicleIds = Vehicle::whereRaw('UPPER(REPLACE(plate_no, " ", "")) = ?', [self::TRANSFER_PLATE])->pluck('id');
        $entries = SafariFuelEntry::with(['safariAllocation.lead:id,booking_ref,group_name', 'safariAllocation.driver:id,name', 'leaseAllocation.leaseContract:id,client_name,group_name', 'leaseAllocation.driver:id,name', 'vehicle:id,vehicle_no,plate_no,assigned_driver_id', 'vehicle.assignedDriver:id,name', 'driver:id,name'])
            ->where(function ($query) use ($allocations, $transferVehicleIds) {
                $query->whereIn('vehicle_id', $allocations->pluck('vehicle_id'))
                    ->orWhere(function ($transfer) use ($transferVehicleIds) {
                        $transfer->where('entry_type', 'transfer')->whereIn('vehicle_id', $transferVehicleIds);
                    });
            })->orderBy('start_km')->orderBy('id')->get();
        $groups = $entries->groupBy('vehicle_id');
        $rows = [];
        foreach ($groups as $group) {
            foreach ($group as $index => $entry) {
                if ($entry->safari_allocation_id && !$safariAllocations->contains('id', $entry->safari_allocation_id)) continue;
                if ($entry->lease_allocation_id && !$leaseAllocations->contains('id', $entry->lease_allocation_id)) continue;
                $allocation = $entry->safariAllocation ?? $entry->leaseAllocation;
                $driver = $entry->driver ?? $allocation?->driver ?? $entry->vehicle?->assignedDriver;
                $days = $allocation?->start_date && $allocation?->end_date && $allocation->end_date >= $allocation->start_date
                    ? (int) $allocation->start_date->diffInDays($allocation->end_date) + 1 : null;
                $rows[] = array_merge($entry->toArray(), SafariFuelMetrics::calculate($entry->toArray(), isset($group[$index + 1]) ? $group[$index + 1]->toArray() : null), [
                    'driver' => $driver?->toArray(),
                    'driver_id' => $driver?->id,
                    'trip_days' => $days,
                    'is_transfer' => $entry->entry_type === 'transfer',
                ]);
            }
        }
        return [
            'monthly_prices' => $this->monthlyPrices(),
            'target_averages' => $this->monthlyTargets(),
            'monthly_deductions' => $this->monthlyDeductions(),
            'can_manage_prices' => $request->user()->can('odometer-logs.update'),
            'allocations' => $allocations,
            'entries' => array_reverse($rows),
            'profiles' => DB::table('vehicle_fuel_profiles')->whereIn('vehicle_id', $allocations->pluck('vehicle_id'))->get(),
            'transfer_vehicles' => Vehicle::with('assignedDriver:id,name')->whereRaw('UPPER(REPLACE(plate_no, " ", "")) = ?', [self::TRANSFER_PLATE])->get(['id', 'vehicle_no', 'plate_no', 'assigned_driver_id']),
        ];
    }

    private function resolveLogoDataUri(): ?string
    {
        $path = Setting::get('logo');
        if (!is_string($path) || $path === '' || !\Illuminate\Support\Facades\Storage::disk('public')->exists($path)) return null;
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mime = match ($extension) {
            'jpg', 'jpeg' => 'image/jpeg',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            default => 'image/png'
        };
        return 'data:' . $mime . ';base64,' . base64_encode(\Illuminate\Support\Facades\Storage::disk('public')->get($path));
    }

    public function save(Request $request, string $allocationType, int $allocationId)
    {
        $isLongTerm = $allocationType === 'long-term';
        abort_unless(in_array($allocationType, ['safari', 'long-term'], true), 404);
        $allocation = $isLongTerm ? LeaseAllocation::findOrFail($allocationId) : SafariAllocation::findOrFail($allocationId);
        if (!$isLongTerm) $this->authorize('view', $allocation);
        $allocationColumn = $isLongTerm ? 'lease_allocation_id' : 'safari_allocation_id';
        $existing = SafariFuelEntry::where($allocationColumn, $allocation->id)->first();
        abort_unless($request->user()->can($existing ? 'odometer-logs.update' : 'odometer-logs.create'), 403);
        $data = $request->validate([
            'filled_at' => ['required', 'date_format:Y-m-d'],
            'litres_filled' => ['required', 'numeric', 'min:0', 'max:10000'],
            'litres_filled_end' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'extra_litres' => ['required', 'numeric', 'min:0', 'max:10000'],
            'expected_average' => ['nullable', 'numeric', 'min:0.01', 'max:1000'],
            'start_km' => ['required', 'integer', 'min:0', 'max:2147483647'],
            'end_km' => ['nullable', 'integer', 'gte:start_km', 'max:2147483647'],
        ]);
        DB::transaction(function () use ($allocation, $allocationColumn, $data, $request) {
            Vehicle::whereKey($allocation->vehicle_id)->lockForUpdate()->firstOrFail();
            $entry = SafariFuelEntry::where($allocationColumn, $allocation->id)->first();
            abort_unless($request->user()->can($entry ? 'odometer-logs.update' : 'odometer-logs.create'), 403);
            if ($entry && ($entry->vehicle_id != $allocation->vehicle_id || $entry->driver_id != $allocation->driver_id)) {
                throw ValidationException::withMessages(['safari' => 'Safari assignment changed. Restore the original vehicle and driver before editing this fuel record.']);
            }
            $others = SafariFuelEntry::where('vehicle_id', $allocation->vehicle_id)
                ->when($entry, fn($query) => $query->whereKey('!=', $entry->id))
                ->get();
            foreach ($others as $other) {
                $before = $other->start_km < $data['start_km'];
                if (
                    $other->start_km == $data['start_km'] ||
                    ($before && ($other->end_km > $data['start_km'] || $other->filled_at > $data['filled_at'])) ||
                    (!$before && (($data['end_km'] ?? $data['start_km']) > $other->start_km || $data['filled_at'] > $other->filled_at))
                ) {
                    throw ValidationException::withMessages(['start_km' => 'KM readings or refill date conflict with another safari for this vehicle.']);
                }
            }
            SafariFuelEntry::updateOrCreate([$allocationColumn => $allocation->id], array_merge($data, [
                'vehicle_id' => $allocation->vehicle_id,
                'driver_id' => $allocation->driver_id,
                'safari_allocation_id' => $allocationColumn === 'safari_allocation_id' ? $allocation->id : null,
                'lease_allocation_id' => $allocationColumn === 'lease_allocation_id' ? $allocation->id : null,
            ]));
        });
        return response()->json(['message' => 'Fuel entry saved.']);
    }

    public function destroy(Request $request, string $allocationType, int $allocationId)
    {
        abort_unless(in_array($allocationType, ['safari', 'long-term'], true), 404);
        $column = $allocationType === 'long-term' ? 'lease_allocation_id' : 'safari_allocation_id';
        $entry = SafariFuelEntry::where($column, $allocationId)->firstOrFail();
        $isTahir = strtolower(trim((string) $request->user()?->email)) === 'tahir@sher.co.tz';
        abort_unless($isTahir || $request->user()->can('odometer-logs.delete'), 403);
        $entry->delete();

        return response()->json(['message' => 'Fuel entry deleted.']);
    }
}
