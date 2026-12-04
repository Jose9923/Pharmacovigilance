<?php

namespace App\Services;

use App\Models\Medication;
use App\Repositories\MedicationRepository;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

class MedicationService
{
    public function __construct(private readonly MedicationRepository $medications) {}

    public function all(): Collection
    {
        return $this->medications->all();
    }

    public function paginate(int $page, int $perPage): LengthAwarePaginator
    {
        return $this->medications->paginate($page, $perPage);
    }

    public function findOrFail(int $id): Medication
    {
        return $this->medications->findOrFail($id);
    }

    public function create(array $data): Medication
    {
        return $this->medications->create($data);
    }

    public function update(int $id, array $data): Medication
    {
        DB::beginTransaction();

        try {
            $medication = $this->medications->lockForUpdate($id);

            if (isset($data['lot_number']) && $data['lot_number'] !== $medication->lot_number
                && $this->medications->hasAlerts($medication)) {
                throw new ConflictHttpException('The lot number cannot be changed because this medication has recorded alerts.');
            }

            $medication = $this->medications->updateLockedMedication($medication, $data);
            DB::commit();

            return $medication;
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }
    }

    public function delete(int $id): void
    {
        $this->medications->delete($id);
    }

    public function searchByLot(array $filters): Collection
    {
        $range = PurchaseDateRange::fromFilters($filters);

        $lots = $filters['lots'] ?? [$filters['lot']];

        return $this->medications->searchByLots($lots, $range->start, $range->endExclusive);
    }
}
