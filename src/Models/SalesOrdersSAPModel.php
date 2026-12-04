<?php

namespace julio101290\boilerplateservicelayer\Models;

use CodeIgniter\Model;

class SalesOrdersSAPModel extends Model
{
    protected $table            = 'sales_orders_sap';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = true;
    protected $protectFields    = true;

    protected $allowedFields = [
        'idEmpresa',
        'idSucursal',
        'bplIdSAP',
        'seriesSAP',
        'seriesName',
        'codigo',
        'tipoVenta',
        'whsCode',
        'idPriceList',
        'namePriceList',
        'idVendedor',
        'nombreVendedor',
        'slpCodeSAP',
        'ownerCodeSAP',
        'cardCode',
        'cardName',
        'rfc',
        'cntctCode',
        'numAtCard',
        'moneda',
        'tipoCambio',
        'fecha',
        'fechaEntrega',
        'fechaDocumento',
        'groupNum',
        'groupNumName',
        'paymentMethod',
        'proyecto',
        'regimenFiscal',
        'timbrar',
        'usoCFDI',
        'metodoPago',
        'cfdiVersion',
        'cfdiTipoRel',
        'cfdiRelUUID',
        'reembolso',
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
        'status',
        'sapSynced',
        'sapDocEntry',
        'sapDocNum',
        'UUID',
        'auth_required',
        'auth_whs_code',
        'auth_max_allowed',
        'auth_max_applied',
        'authorized_by',
        'authorized_by_name',
        'authorized_at',
        'auth_notes',
        'created_by',
        'updated_by',
    ];

    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';
    protected $deletedField  = 'deleted_at';

    public function getNextFolio(int $idEmpresa, int $idSucursal): int
    {
        $row = $this->builder()
            ->selectMax('codigo', 'maxCodigo')
            ->where('idEmpresa', $idEmpresa)
            ->where('idSucursal', $idSucursal)
            ->get()
            ->getRowArray();

        return ((int) ($row['maxCodigo'] ?? 0)) + 1;
    }
}