<?php

namespace julio101290\boilerplateservicelayer\Models;

use CodeIgniter\Model;

class PurchaseRequestsSAPModel extends Model
{
    protected $table            = 'purchase_requests_sap';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = true;
    protected $allowedFields    = [
        'idEmpresa',
        'idSucursal',
        'bplIdSAP',
        'seriesSAP',
        'seriesName',
        'codigo',
        'docType',
        'reqType',
        'requesterCode',
        'requesterName',
        'departmentCode',
        'departmentName',
        'notifyEmail',
        'requesterEmail',
        'whsCode',
        'prioridad',
        'docEntryLLS',
        'idSolicitanteWeb',
        'nombreCapturoWeb',
        'ownerCodeSAP',
        'ownerNameSAP',
        'autorizadorUserId',
        'nombreAutorizador',
        'authorizedStatus',
        'authorizedComment',
        'authorized_by',
        'authorized_at',
        'moneda',
        'tipoCambio',
        'fecha',
        'fechaValidoHasta',
        'fechaDocumento',
        'fechaNecesaria',
        'proyecto',
        'porcIva',
        'neto',
        'impuesto',
        'total',
        'observaciones',
        'productos',
        'UUID',
        'status',
        'sapSynced',
        'sapDocEntry',
        'sapDocNum',
        'created_by',
        'updated_by',
    ];

    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';
    protected $deletedField  = 'deleted_at';

    public function getNextFolio(int $idEmpresa, int$idSucursal): int
    {
        $row =$this->withDeleted()
            ->selectMax('codigo', 'maxCodigo')
            ->where('idEmpresa', $idEmpresa)
            ->where('idSucursal', $idSucursal)
            ->first();

        return ((int) ($row['maxCodigo'] ?? 0)) + 1;
    }
}
