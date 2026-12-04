<?php

namespace App\Services;

use App\Models\Medication;
use App\Repositories\MedicationRepository;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

/**
 * Gestiona el catálogo de medicamentos y las búsquedas de compras por lote.
 */
class MedicationService
{
    /**
     * Define el repositorio utilizado para consultar y modificar medicamentos.
     *
     * @param MedicationRepository $medications Repositorio del catálogo de medicamentos.
     */
    public function __construct(private readonly MedicationRepository $medications)
    {
    }

    /**
     * Lista el catálogo de medicamentos en orden de registro.
     *
     * @return Collection<int, Medication>
     */
    public function all(): Collection
    {
        return $this->medications->all();
    }

    /**
     * Obtiene una página del catálogo de medicamentos.
     *
     * @param int $page Número de página, a partir de uno.
     * @param int $perPage Cantidad máxima de registros por página.
     *
     * @return LengthAwarePaginator<int, Medication>
     */
    public function paginate(int $page, int $perPage): LengthAwarePaginator
    {
        return $this->medications->paginate($page, $perPage);
    }

    /**
     * Busca la ficha de un medicamento por su identificador.
     *
     * @param int $id Identificador del medicamento.
     *
     * @return Medication
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException Si el registro solicitado no existe.
     */
    public function findOrFail(int $id): Medication
    {
        return $this->medications->findOrFail($id);
    }

    /**
     * Registra un medicamento con su número de lote.
     *
     * @param array{name: string, lot_number: string} $data Nombre y número de lote del medicamento.
     *
     * @return Medication
     */
    public function create(array $data): Medication
    {
        return $this->medications->create($data);
    }

    /**
     * Actualiza el medicamento y protege el número de lote si ya se enviaron alertas.
     *
     * @param int $id Identificador del medicamento.
     * @param array{name?: string, lot_number?: string} $data Nombre y número de lote del medicamento.
     *
     * @return Medication
     *
     * @throws ConflictHttpException Si se intenta cambiar un lote que ya tiene alertas.
     */
    public function update(int $id, array $data): Medication
    {
        DB::beginTransaction();

        try {
            $medication = $this->medications->lockForUpdate($id);

            if (
                isset($data['lot_number']) && $data['lot_number'] !== $medication->lot_number
                && $this->medications->hasAlerts($medication)
            ) {
                throw new ConflictHttpException(
                    'The lot number cannot be changed because this medication has recorded alerts.'
                );
            }

            $medication = $this->medications->updateLockedMedication($medication, $data);
            DB::commit();

            return $medication;
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }
    }

    /**
     * Elimina el medicamento indicado del catálogo.
     *
     * @param int $id Identificador del medicamento.
     *
     * @return void
     */
    public function delete(int $id): void
    {
        $this->medications->delete($id);
    }

    /**
     * Busca los medicamentos de uno o varios lotes con compras dentro del periodo indicado.
     *
     * @param array<string, mixed> $filters Uno o varios números de lote y fechas de compra opcionales.
     *
     * @return Collection<int, Medication>
     */
    public function searchByLot(array $filters): Collection
    {
        $range = PurchaseDateRange::fromFilters($filters);

        $lots = $filters['lots'] ?? [$filters['lot']];

        return $this->medications->searchByLots($lots, $range->start, $range->endExclusive);
    }
}
