<?php

namespace julio101290\boilerplateservicelayer\Models;

use CodeIgniter\Model;

class PurchaseOrdersSAPModel extends Model {

    protected $table = 'purchase_orders_sap';
    protected $primaryKey = 'id';
    protected $useAutoIncrement = true;
    protected $returnType = 'array';
    protected $useSoftDeletes = true;
    protected $allowedFields = [
        'idEmpresa',
        'idSucursal',
        'bplIdSAP',
        'seriesSAP',
        'seriesName',
        'codigo',
        'tipoCompra',
        'whsCode',
        'prioridad',
        'idComprador',
        'nombreComprador',
        'ownerCodeSAP',
        'autorizadorUserId',
        'nombreAutorizador',
        'authorizedStatus',
        'authorizedComment',
        'authorized_by',
        'authorized_at',
        'cardCode',
        'cardName',
        'rfc',
        'cntctCode',
        'numAtCard',
        'emailProveedor',
        'moneda',
        'tipoCambio',
        'fecha',
        'fechaEntrega',
        'fechaDocumento',
        'groupNum',
        'groupNumName',
        'paymentMethod',
        'proyecto',
        'usoCFDI',
        'baseType',
        'baseEntry',
        'baseDocNum',
        'porcIva',
        'descuentoPrcnt',
        'descuentoSum',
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
        'mailSent',
        'lastMailSentAt',
        'created_by',
        'updated_by',
    ];
    protected $useTimestamps = true;
    protected $createdField = 'created_at';
    protected $updatedField = 'updated_at';
    protected $deletedField = 'deleted_at';

    public function getNextFolio(int $idEmpresa, int $idSucursal): int {
        $row = $this->withDeleted()
                ->selectMax('codigo', 'maxCodigo')
                ->where('idEmpresa', $idEmpresa)
                ->where('idSucursal', $idSucursal)
                ->first();

        return ((int) ($row['maxCodigo'] ?? 0)) + 1;
    }
}