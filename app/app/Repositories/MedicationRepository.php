<?php

namespace App\Repositories;

use App\Models\Medication;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

class MedicationRepository
{
    public function all(): Collection
    {
        return Medication::query()->orderBy('id')->get();
    }

    public function paginate(int $page, int $perPage): LengthAwarePaginator
    {
        return QueryPagination::paginate(Medication::query()->orderBy('id'), $page, $perPage);
    }

    public function findOrFail(int $id): Medication
    {
        return Medication::query()->findOrFail($id);
    }

    public function create(array $data): Medication
    {
        return Medication::query()->create($data);
    }

    public function update(int $id, array $data): Medication
    {
        $medication = $this->findOrFail($id);
        $medication->update($data);

        return $medication;
    }

    public function delete(int $id): void
    {
        $this->findOrFail($id)->delete();
    }

    public function lockForUpdate(int $id): Medication
    {
        return Medication::query()->lockForUpdate()->findOrFail($id);
    }

    public function hasAlerts(Medication $medication): bool
    {
        return $medication->alerts()->exists();
    }

    public function updateLockedMedication(Medication $medication, array $data): Medication
    {
        $medication->update($data);

        return $medication;
    }

    public function searchByLots(array $lots, string $start, string $endExclusive): Collection
    {
        return Medication::query()
            ->select(['id', 'name', 'lot_number'])
            ->whereIn('lot_number', $lots)
            ->whereRelation('orders', [
                ['purchase_date', '>=', $start],
                ['purchase_date', '<', $endExclusive],
            ])
            ->orderBy('name')
            ->orderBy('id')
            ->get();
    }
}
