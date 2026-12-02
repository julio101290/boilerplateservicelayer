<?php

namespace julio101290\boilerplateservicelayer\Models;

use CodeIgniter\Model;

class InvoicesSAPModel extends Model
{
    protected $table            = 'invoices_sap';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = true;
    protected $protectFields    = true;

    protected $allowedFields = [
        'idEmpresa',
        'idSucursal',
        'bplIdSAP',
        'docCategory',
        'sapObjType',
        'isReserve',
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
        'fechaVencimiento',
        'fechaDocumento',
        'groupNum',
        'groupNumName',
        'paymentMethod',
        'proyecto',
        'payToCode',
        'shipToCode',
        'billStreet',
        'billStreetNo',
        'billBlock',
        'billCity',
        'billZipCode',
        'billCounty',
        'billState',
        'billCountry',
        'billBuilding',
        'regimenFiscal',
        'timbrar',
        'usoCFDI',
        'metodoPago',
        'cfdiVersion',
        'cfdiTipoRel',
        'cfdiRelUUID',
        'cfdiPeriod',
        'cfdiMonths',
        'cfdiYear',
        'reembolso',
        'dpmPrcnt',
        'anticipoTotal',
        'downPaymentsJson',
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
        'folioFiscal',
        'archivoXML',
        'archivoPDF',
        'errorTimbrado',
        'UUID',
        'created_by',
        'updated_by',
    ];

    protected $useTimestamps = true;
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';
    protected $deletedField  = 'deleted_at';

    public function getNextFolio(int $idEmpresa, int $idSucursal, string $docCategory = 'INV'): int
    {
        $row = $this->builder()
            ->selectMax('codigo', 'maxCodigo')
            ->where('idEmpresa', $idEmpresa)
            ->where('idSucursal', $idSucursal)
            ->where('docCategory', $docCategory)
            ->get()
            ->getRowArray();

        return ((int) ($row['maxCodigo'] ?? 0)) + 1;
    }
}