<?php

namespace julio101290\boilerplateservicelayer\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateInvoicesSap extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id' => [
                'type'           => 'INT',
                'constraint'     => 11,
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'idEmpresa' => [
                'type'       => 'INT',
                'constraint' => 11,
                'default'    => 1,
            ],
            'idSucursal' => [
                'type'       => 'INT',
                'constraint' => 11,
                'default'    => 0,
            ],
            'bplIdSAP' => [
                'type'       => 'INT',
                'constraint' => 11,
                'default'    => 0,
            ],
            // Tipo de documento: INV=Factura Deudores, RES=Factura Reserva, DPM=Factura Anticipo, CN=Nota Crédito
            'docCategory' => [
                'type'       => 'VARCHAR',
                'constraint' => 10,
                'default'    => 'INV',
            ],
            'sapObjType' => [
                'type'       => 'INT',
                'constraint' => 11,
                'default'    => 13, // 13=OINV, 203=ODPI, 14=ORIN
            ],
            'isReserve' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 0,
            ],
            'seriesSAP' => [
                'type'       => 'INT',
                'constraint' => 11,
                'null'       => true,
            ],
            'seriesName' => [
                'type'       => 'VARCHAR',
                'constraint' => 20,
                'null'       => true,
            ],
            'codigo' => [
                'type'       => 'INT',
                'constraint' => 11,
                'default'    => 1,
            ],
            'tipoVenta' => [
                'type'       => 'CHAR',
                'constraint' => 1,
                'default'    => 'C',
            ],
            'whsCode' => [
                'type'       => 'VARCHAR',
                'constraint' => 20,
                'null'       => true,
            ],
            'idPriceList' => [
                'type'       => 'INT',
                'constraint' => 11,
                'default'    => 0,
            ],
            'namePriceList' => [
                'type'       => 'VARCHAR',
                'constraint' => 60,
                'null'       => true,
            ],
            'idVendedor' => [
                'type'       => 'INT',
                'constraint' => 11,
                'default'    => 0,
            ],
            'nombreVendedor' => [
                'type'       => 'VARCHAR',
                'constraint' => 150,
                'null'       => true,
            ],
            'slpCodeSAP' => [
                'type'       => 'INT',
                'constraint' => 11,
                'null'       => true,
            ],
            'ownerCodeSAP' => [
                'type'       => 'INT',
                'constraint' => 11,
                'null'       => true,
            ],
            'cardCode' => [
                'type'       => 'VARCHAR',
                'constraint' => 30,
            ],
            'cardName' => [
                'type'       => 'VARCHAR',
                'constraint' => 200,
                'null'       => true,
            ],
            'rfc' => [
                'type'       => 'VARCHAR',
                'constraint' => 25,
                'null'       => true,
            ],
            'cntctCode' => [
                'type'       => 'INT',
                'constraint' => 11,
                'null'       => true,
            ],
            'numAtCard' => [
                'type'       => 'VARCHAR',
                'constraint' => 100,
                'null'       => true,
            ],
            'moneda' => [
                'type'       => 'VARCHAR',
                'constraint' => 10,
                'default'    => 'MXP',
            ],
            'tipoCambio' => [
                'type'       => 'DECIMAL',
                'constraint' => '14,6',
                'default'    => 1.000000,
            ],
            'fecha' => [
                'type' => 'DATE', // DocDate
            ],
            'fechaVencimiento' => [
                'type' => 'DATE', // DocDueDate
            ],
            'fechaDocumento' => [
                'type' => 'DATE', // TaxDate
            ],
            'groupNum' => [
                'type'       => 'INT',
                'constraint' => 11,
                'null'       => true,
            ],
            'groupNumName' => [
                'type'       => 'VARCHAR',
                'constraint' => 100,
                'null'       => true,
            ],
            'paymentMethod' => [
                'type'       => 'VARCHAR',
                'constraint' => 20,
                'null'       => true,
            ],
            'proyecto' => [
                'type'       => 'VARCHAR',
                'constraint' => 50,
                'null'       => true,
            ],
            // --- Logística / Dirección Fiscal (INV12 / AddressExtension) ---
            'payToCode' => [
                'type'       => 'VARCHAR',
                'constraint' => 60,
                'null'       => true,
            ],
            'shipToCode' => [
                'type'       => 'VARCHAR',
                'constraint' => 60,
                'null'       => true,
            ],
            'billStreet' => [
                'type'       => 'VARCHAR',
                'constraint' => 120,
                'null'       => true,
            ],
            'billStreetNo' => [
                'type'       => 'VARCHAR',
                'constraint' => 40,
                'null'       => true,
            ],
            'billBlock' => [
                'type'       => 'VARCHAR',
                'constraint' => 100,
                'null'       => true,
            ],
            'billCity' => [
                'type'       => 'VARCHAR',
                'constraint' => 100,
                'null'       => true,
            ],
            'billZipCode' => [
                'type'       => 'VARCHAR',
                'constraint' => 20,
                'null'       => true,
            ],
            'billCounty' => [
                'type'       => 'VARCHAR',
                'constraint' => 100,
                'null'       => true,
            ],
            'billState' => [
                'type'       => 'VARCHAR',
                'constraint' => 10,
                'null'       => true,
            ],
            'billCountry' => [
                'type'       => 'VARCHAR',
                'constraint' => 5,
                'default'    => 'MX',
            ],
            'billBuilding' => [
                'type'       => 'VARCHAR',
                'constraint' => 100,
                'null'       => true,
            ],
            // --- Timbrado CFDI 4.0 y Factura Global ---
            'regimenFiscal' => [
                'type'       => 'VARCHAR',
                'constraint' => 50,
                'null'       => true,
            ],
            'timbrar' => [
                'type'       => 'CHAR',
                'constraint' => 2,
                'default'    => 'Y',
            ],
            'usoCFDI' => [
                'type'       => 'VARCHAR',
                'constraint' => 10,
                'default'    => 'G01',
            ],
            'metodoPago' => [
                'type'       => 'VARCHAR',
                'constraint' => 10,
                'default'    => 'PUE',
            ],
            'cfdiVersion' => [
                'type'       => 'VARCHAR',
                'constraint' => 10,
                'default'    => '4.0',
            ],
            'cfdiTipoRel' => [
                'type'       => 'VARCHAR',
                'constraint' => 5,
                'null'       => true,
            ],
            'cfdiRelUUID' => [
                'type' => 'TEXT',
                'null' => true,
            ],
            'cfdiPeriod' => [
                'type'       => 'VARCHAR',
                'constraint' => 5,
                'null'       => true, // U_B1SYS_CFDiPeriod (01..05)
            ],
            'cfdiMonths' => [
                'type'       => 'VARCHAR',
                'constraint' => 5,
                'null'       => true, // U_B1SYS_CFDiMonths (01..18)
            ],
            'cfdiYear' => [
                'type'       => 'VARCHAR',
                'constraint' => 4,
                'null'       => true, // U_B1SYS_CFDiYear
            ],
            'reembolso' => [
                'type'       => 'CHAR',
                'constraint' => 1,
                'default'    => 'N',
            ],
            // --- Anticipo (ODPI) y Anticipos aplicados (DownPaymentsToDraw) ---
            'dpmPrcnt' => [
                'type'       => 'DECIMAL',
                'constraint' => '10,4',
                'default'    => 100.0000,
            ],
            'anticipoTotal' => [
                'type'       => 'DECIMAL',
                'constraint' => '18,2',
                'default'    => 0.00,
            ],
            'downPaymentsJson' => [
                'type' => 'LONGTEXT',
                'null' => true,
            ],
            // --- Documento Base (Copiar De: OQUT=23, ORDR=17, ODLN=15, OINV=13) ---
            'baseType' => [
                'type'       => 'INT',
                'constraint' => 11,
                'null'       => true,
            ],
            'baseEntry' => [
                'type'       => 'INT',
                'constraint' => 11,
                'null'       => true,
            ],
            'baseDocNum' => [
                'type'       => 'VARCHAR',
                'constraint' => 30,
                'null'       => true,
            ],
            // --- Totales y Partidas ---
            'porcIva' => [
                'type'       => 'DECIMAL',
                'constraint' => '10,2',
                'default'    => 16.00,
            ],
            'descuentoPrcnt' => [
                'type'       => 'DECIMAL',
                'constraint' => '10,4',
                'default'    => 0.0000,
            ],
            'descuentoSum' => [
                'type'       => 'DECIMAL',
                'constraint' => '18,2',
                'default'    => 0.00,
            ],
            'neto' => [
                'type'       => 'DECIMAL',
                'constraint' => '18,2',
                'default'    => 0.00,
            ],
            'impuesto' => [
                'type'       => 'DECIMAL',
                'constraint' => '18,2',
                'default'    => 0.00,
            ],
            'total' => [
                'type'       => 'DECIMAL',
                'constraint' => '18,2',
                'default'    => 0.00,
            ],
            'observaciones' => [
                'type' => 'TEXT',
                'null' => true,
            ],
            'productos' => [
                'type' => 'LONGTEXT',
                'null' => true,
            ],
            // --- Estatus SAP y Timbrado ---
            'status' => [
                'type'       => 'VARCHAR',
                'constraint' => 10,
                'default'    => 'BOR', // BOR, ABI, TIM, ERR, PAG, CER, CAN
            ],
            'sapSynced' => [
                'type'       => 'TINYINT',
                'constraint' => 1,
                'default'    => 0,
            ],
            'sapDocEntry' => [
                'type'       => 'INT',
                'constraint' => 11,
                'null'       => true,
            ],
            'sapDocNum' => [
                'type'       => 'INT',
                'constraint' => 11,
                'null'       => true,
            ],
            'folioFiscal' => [
                'type'       => 'VARCHAR',
                'constraint' => 100,
                'null'       => true,
            ],
            'archivoXML' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'null'       => true,
            ],
            'archivoPDF' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'null'       => true,
            ],
            'errorTimbrado' => [
                'type' => 'TEXT',
                'null' => true,
            ],
            'UUID' => [
                'type'       => 'VARCHAR',
                'constraint' => 64,
            ],
            'created_by' => [
                'type'       => 'INT',
                'constraint' => 11,
                'null'       => true,
            ],
            'updated_by' => [
                'type'       => 'INT',
                'constraint' => 11,
                'null'       => true,
            ],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
            'deleted_at' => ['type' => 'DATETIME', 'null' => true],
        ]);

        $this->forge->addKey('id', true);
        $this->forge->addKey('UUID');
        $this->forge->addKey(['idEmpresa', 'idSucursal', 'docCategory']);
        $this->forge->addKey(['sapObjType', 'sapDocEntry']);
        $this->forge->createTable('invoices_sap', true);

        // Tabla de Log de Modificaciones y Eventos de Facturación
        $this->forge->addField([
            'id' => [
                'type'           => 'BIGINT',
                'constraint'     => 20,
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'idInvoice' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
            ],
            'uuidInvoice' => [
                'type'       => 'VARCHAR',
                'constraint' => 64,
                'null'       => true,
            ],
            'sapObjType' => [
                'type'       => 'INT',
                'constraint' => 11,
                'null'       => true,
            ],
            'sapDocEntry' => [
                'type'       => 'INT',
                'constraint' => 11,
                'null'       => true,
            ],
            'sapDocNum' => [
                'type'       => 'INT',
                'constraint' => 11,
                'null'       => true,
            ],
            'action' => [
                'type'       => 'VARCHAR',
                'constraint' => 40,
            ],
            'description' => [
                'type' => 'TEXT',
            ],
            'changes_json' => [
                'type' => 'LONGTEXT',
                'null' => true,
            ],
            'payload_json' => [
                'type' => 'LONGTEXT',
                'null' => true,
            ],
            'user_id' => [
                'type'       => 'INT',
                'constraint' => 11,
                'null'       => true,
            ],
            'username' => [
                'type'       => 'VARCHAR',
                'constraint' => 100,
                'null'       => true,
            ],
            'ip_address' => [
                'type'       => 'VARCHAR',
                'constraint' => 45,
                'null'       => true,
            ],
            'created_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
        ]);

        $this->forge->addKey('id', true);
        $this->forge->addKey('idInvoice');
        $this->forge->addKey('sapDocEntry');
        $this->forge->createTable('invoices_sap_logs', true);
    }

    public function down()
    {
        $this->forge->dropTable('invoices_sap_logs', true);
        $this->forge->dropTable('invoices_sap', true);
    }
}