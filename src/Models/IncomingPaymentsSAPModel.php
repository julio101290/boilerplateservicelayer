<?php

namespace julio101290\boilerplateservicelayer\Models;

use CodeIgniter\Model;

class IncomingPaymentsSAPModel extends Model
{
    protected $table            = 'incoming_payments_sap';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = true;
    protected $useTimestamps    = true;
    protected $createdField     = 'created_at';
    protected $updatedField     = 'updated_at';
    protected $deletedField     = 'deleted_at';

    protected $allowedFields = [
        'UUID',
        'idEmpresa',
        'idSucursal',
        'bplIdSAP',
        'codigo',
        'docType',
        'seriesSAP',
        'seriesName',
        'cardCode',
        'cardName',
        'rfc',
        'payToCode',
        'address',
        'cntctCode',
        'fecha',
        'fechaVencimiento',
        'fechaDocumento',
        'counterReference',
        'docCurrency',
        'docRate',
        'payOnAccount',
        'onAccountSum',
        'controlAccount',
        'paymentMean',
        'transferAccount',
        'transferSum',
        'transferDate',
        'transferReference',
        'cashAccount',
        'cashSum',
        'checksJson',
        'checkSum',
        'invoicesTotal',
        'totalPago',
        'invoicesJson',
        'accountsJson',
        'timbrar',
        'fechaPago',
        'horaPago',
        'formaPagoSAT',
        'pagoPesos',
        'gloPaymentType',
        'gloCodeMov',
        'fzAuxiliar',
        'rfcEmisorCtaOrd',
        'ctaOrdenante',
        'nomBancoOrdExt',
        'tipoCadPago',
        'certPago',
        'cadPago',
        'selloPago',
        'tipoCanPago',
        'folioFiscalCan',
        'comentarios',
        'comentariosDiario',
        'status',
        'sapSynced',
        'sapDocEntry',
        'sapDocNum',
        'folioFiscal',
        'archivoXML',
        'archivoPDF',
        'errorTimbrado',
        'idUsuario',
        'nombreUsuario',
        'created_by',
        'updated_by',
    ];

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