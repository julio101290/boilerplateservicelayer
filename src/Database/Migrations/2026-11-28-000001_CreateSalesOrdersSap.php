<?php

namespace julio101290\boilerplateservicelayer\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateSalesOrdersSap extends Migration
{
    public function up()
    {
        // 1. Tabla principal de Órdenes de Venta SAP (borrador local + vínculo SAP)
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
                'default'    => 'C', // C=Cliente, I=Interno, E=Externo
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
                'type' => 'DATE', // DocDate (Contabilización)
            ],
            'fechaEntrega' => [
                'type' => 'DATE', // DocDueDate (Entrega)
            ],
            'fechaDocumento' => [
                'type' => 'DATE', // TaxDate (Documento)
            ],
            'groupNum' => [
                'type'       => 'INT',
                'constraint' => 11,
                'null'       => true, // Condiciones de pago OCTG
            ],
            'groupNumName' => [
                'type'       => 'VARCHAR',
                'constraint' => 100,
                'null'       => true,
            ],
            'paymentMethod' => [
                'type'       => 'VARCHAR',
                'constraint' => 20,
                'null'       => true, // Forma de pago OPYM / PeyMethod (01,03,28,99)
            ],
            'proyecto' => [
                'type'       => 'VARCHAR',
                'constraint' => 50,
                'null'       => true,
            ],
            // --- Datos Fiscales / Timbrado (preparados para Factura OINV) ---
            'regimenFiscal' => [
                'type'       => 'VARCHAR',
                'constraint' => 50,
                'null'       => true,
            ],
            'timbrar' => [
                'type'       => 'CHAR',
                'constraint' => 2,
                'default'    => 'Y', // Y=SI, N=NO
            ],
            'usoCFDI' => [
                'type'       => 'VARCHAR',
                'constraint' => 10,
                'default'    => 'G01',
            ],
            'metodoPago' => [
                'type'       => 'VARCHAR',
                'constraint' => 10,
                'default'    => 'PUE', // PUE, PPD, NA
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
            'reembolso' => [
                'type'       => 'CHAR',
                'constraint' => 1,
                'default'    => 'N',
            ],
            // --- Referencia Copiar De (Oferta OQUT = 23) ---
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
            // --- Totales y detalle ---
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
            // --- Estatus y sincronización SAP ---
            'status' => [
                'type'       => 'VARCHAR',
                'constraint' => 10,
                'default'    => 'BOR', // BOR=Borrador, ABI=Abierta SAP, ENT=Entregada, FAC=Facturada, CER=Cerrada, CAN=Cancelada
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
        $this->forge->addKey(['idEmpresa', 'idSucursal']);
        $this->forge->addKey('sapDocEntry');
        $this->forge->addKey('baseEntry');
        $this->forge->createTable('sales_orders_sap', true);

        // 2. Tabla de Log de Modificaciones y Eventos por Orden de Venta
        $this->forge->addField([
            'id' => [
                'type'           => 'BIGINT',
                'constraint'     => 20,
                'unsigned'       => true,
                'auto_increment' => true,
            ],
            'idOrder' => [
                'type'       => 'INT',
                'constraint' => 11,
                'unsigned'   => true,
            ],
            'uuidOrder' => [
                'type'       => 'VARCHAR',
                'constraint' => 64,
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
                'constraint' => 40, // CREATE, UPDATE, SEND_SAP, COPY_TO_DELIVERY, COPY_TO_INVOICE, VALES_CREATE, VALES_CANCEL, VALES_REPRINT, DELETE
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
        $this->forge->addKey('idOrder');
        $this->forge->addKey('sapDocEntry');
        $this->forge->createTable('sales_orders_sap_logs', true);
    }

    public function down()
    {
        $this->forge->dropTable('sales_orders_sap_logs', true);
        $this->forge->dropTable('sales_orders_sap', true);
    }
}