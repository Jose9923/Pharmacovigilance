<?php

namespace App\Repositories;

use App\Models\Medication;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Consulta el catálogo de medicamentos, sus lotes y la existencia de alertas asociadas.
 */
class MedicationRepository
{
    /**
     * Obtiene los medicamentos en orden de identificador.
     *
     * @return Collection<int, Medication>
     */
    public function all(): Collection
    {
        return Medication::query()->orderBy('id')->get();
    }

    /**
     * Consulta una página del catálogo ordenada por identificador.
     *
     * @param int $page Número de página, a partir de uno.
     * @param int $perPage Cantidad máxima de registros por página.
     *
     * @return LengthAwarePaginator<int, Medication>
     */
    public function paginate(int $page, int $perPage): LengthAwarePaginator
    {
        return QueryPagination::paginate(Medication::query()->orderBy('id'), $page, $perPage);
    }

    /**
     * Busca un medicamento por su identificador.
     *
     * @param int $id Identificador del medicamento.
     *
     * @return Medication
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException Si el registro solicitado no existe.
     */
    public function findOrFail(int $id): Medication
    {
        return Medication::query()->findOrFail($id);
    }

    /**
     * Guarda un medicamento nuevo en el catálogo.
     *
     * @param array{name: string, lot_number: string} $data Nombre y número de lote del medicamento.
     *
     * @return Medication
     */
    public function create(array $data): Medication
    {
        return Medication::query()->create($data);
    }

    /**
     * Localiza el medicamento y guarda los campos indicados.
     *
     * @param int $id Identificador del medicamento.
     * @param array{name?: string, lot_number?: string} $data Nombre y número de lote del medicamento.
     *
     * @return Medication
     */
    public function update(int $id, array $data): Medication
    {
        $medication = $this->findOrFail($id);
        $medication->update($data);

        return $medication;
    }

    /**
     * Localiza el medicamento y lo elimina del catálogo.
     *
     * @param int $id Identificador del medicamento.
     *
     * @return void
     */
    public function delete(int $id): void
    {
        $this->findOrFail($id)->delete();
    }

    /**
     * Bloquea el medicamento mientras se comprueba si su lote admite modificaciones.
     *
     * @param int $id Identificador del medicamento.
     *
     * @return Medication
     */
    public function lockForUpdate(int $id): Medication
    {
        return Medication::query()->lockForUpdate()->findOrFail($id);
    }

    /**
     * Comprueba si hay alertas registradas para el medicamento.
     *
     * @param Medication $medication Medicamento del catálogo.
     *
     * @return bool
     */
    public function hasAlerts(Medication $medication): bool
    {
        return $medication->alerts()->exists();
    }

    /**
     * Guarda los cambios sobre el medicamento bloqueado por el servicio.
     *
     * @param Medication $medication Medicamento del catálogo.
     * @param array{name?: string, lot_number?: string} $data Nombre y número de lote del medicamento.
     *
     * @return Medication
     */
    public function updateLockedMedication(Medication $medication, array $data): Medication
    {
        $medication->update($data);

        return $medication;
    }

    /**
     * Lista cada medicamento de los lotes indicados que figure en una compra del periodo.
     *
     * @param list<string> $lots Números de lote incluidos en la búsqueda.
     * @param string $start Inicio inclusivo del intervalo de compra.
     * @param string $endExclusive Primer instante que queda fuera del intervalo.
     *
     * @return Collection<int, Medication>
     */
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
