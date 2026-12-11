<?php

namespace julio101290\boilerplateservicelayer\Models;

use CodeIgniter\Model;

class DeliveriesSAPModel extends Model
{
    protected $table            = 'deliveries_sap';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = true;
    protected $protectFields    = true;

    protected $allowedFields = [
        'UUID',
        'idEmpresa',
        'idSucursal',
        'bplIdSAP',
        'deliveryType',
        'sapObjType',
        'seriesSAP',
        'seriesName',
        'codigo',
        'folioInterno',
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
        'horaSalida',
        'proyecto',
        'payToCode',
        'shipToCode',
        'activoF',
        'nombreOlla',
        'chofer',
        'nombreChofer',
        'bomba',
        'empBomba',
        'empBombaName',
        'autorizador',
        'nombreAutorizador',
        'authorized',
        'placa',
        'vehiculo',
        'conductor',
        'reveni',
        'gravaMM',
        'resistencia',
        'quantityC',
        'aceptaDesv',
        'cancelarFlag',
        'docEntryOF',
        'docNumOF',
        'ofStatus',
        'jsonVales',
        'vale',
        'valeUsado',
        'docEntryOV',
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
        'numImpresion',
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

    /**
     * Obtiene el siguiente folio web consecutivo por empresa y sucursal.
     */
    public function getNextFolio(int $idEmpresa, int $idSucursal): int
    {
        $row = $this->withDeleted()
            ->selectMax('codigo', 'maxCodigo')
            ->where('idEmpresa', $idEmpresa)
            ->where('idSucursal', $idSucursal)
            ->first();

        return ((int) ($row['maxCodigo'] ?? 0)) + 1;
    }
}