<?php

namespace julio101290\boilerplateservicelayer\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreatePurchaseOrdersSAPTables extends Migration {

    public function up() {
        // =====================================================================
        // 1. TABLA PRINCIPAL DE ÓRDENES DE COMPRA WEB / SINCRONIZADAS (OPOR)
        // =====================================================================
        if (!$this->db->tableExists('purchase_orders_sap')) {
            $this->forge->addField([
                'id' => [
                    'type' => 'BIGINT',
                    'constraint' => 20,
                    'unsigned' => true,
                    'auto_increment' => true,
                ],
                'idEmpresa' => [
                    'type' => 'INT',
                    'constraint' => 11,
                    'default' => 1,
                ],
                'idSucursal' => [
                    'type' => 'INT',
                    'constraint' => 11,
                    'default' => 0,
                ],
                'bplIdSAP' => [
                    'type' => 'INT',
                    'constraint' => 11,
                    'default' => 0,
                ],
                'seriesSAP' => [
                    'type' => 'INT',
                    'constraint' => 11,
                    'null' => true,
                ],
                'seriesName' => [
                    'type' => 'VARCHAR',
                    'constraint' => 50,
                    'default' => '',
                ],
                'codigo' => [
                    'type' => 'INT',
                    'constraint' => 11,
                    'default' => 1,
                ],
                'tipoCompra' => [
                    'type' => 'VARCHAR',
                    'constraint' => 10,
                    'default' => '',
                ],
                'whsCode' => [
                    'type' => 'VARCHAR',
                    'constraint' => 16,
                    'default' => '',
                ],
                'prioridad' => [
                    'type' => 'VARCHAR',
                    'constraint' => 20,
                    'default' => 'Normal',
                ],
                'idComprador' => [
                    'type' => 'INT',
                    'constraint' => 11,
                    'default' => 0,
                ],
                'nombreComprador' => [
                    'type' => 'VARCHAR',
                    'constraint' => 150,
                    'default' => '',
                ],
                'ownerCodeSAP' => [
                    'type' => 'INT',
                    'constraint' => 11,
                    'null' => true,
                ],
                'autorizadorUserId' => [
                    'type' => 'INT',
                    'constraint' => 11,
                    'null' => true,
                ],
                'nombreAutorizador' => [
                    'type' => 'VARCHAR',
                    'constraint' => 100,
                    'default' => '',
                ],
                'authorizedStatus' => [
                    'type' => 'VARCHAR',
                    'constraint' => 2,
                    'default' => 'U', // U = Sin definir, Y = Autorizada, N = Rechazada
                ],
                'authorizedComment' => [
                    'type' => 'VARCHAR',
                    'constraint' => 150,
                    'null' => true,
                ],
                'authorized_by' => [
                    'type' => 'INT',
                    'constraint' => 11,
                    'null' => true,
                ],
                'authorized_at' => [
                    'type' => 'DATETIME',
                    'null' => true,
                ],
                'cardCode' => [
                    'type' => 'VARCHAR',
                    'constraint' => 30,
                    'default' => '',
                ],
                'cardName' => [
                    'type' => 'VARCHAR',
                    'constraint' => 150,
                    'default' => '',
                ],
                'rfc' => [
                    'type' => 'VARCHAR',
                    'constraint' => 32,
                    'default' => '',
                ],
                'cntctCode' => [
                    'type' => 'INT',
                    'constraint' => 11,
                    'null' => true,
                ],
                'numAtCard' => [
                    'type' => 'VARCHAR',
                    'constraint' => 100,
                    'default' => '',
                ],
                'emailProveedor' => [
                    'type' => 'VARCHAR',
                    'constraint' => 255,
                    'default' => '',
                ],
                'moneda' => [
                    'type' => 'VARCHAR',
                    'constraint' => 10,
                    'default' => 'MXP',
                ],
                'tipoCambio' => [
                    'type' => 'DECIMAL',
                    'constraint' => '18,6',
                    'default' => 1.000000,
                ],
                'fecha' => [
                    'type' => 'DATE',
                    'null' => true,
                ],
                'fechaEntrega' => [
                    'type' => 'DATE',
                    'null' => true,
                ],
                'fechaDocumento' => [
                    'type' => 'DATE',
                    'null' => true,
                ],
                'groupNum' => [
                    'type' => 'INT',
                    'constraint' => 11,
                    'null' => true,
                ],
                'groupNumName' => [
                    'type' => 'VARCHAR',
                    'constraint' => 100,
                    'default' => '',
                ],
                'paymentMethod' => [
                    'type' => 'VARCHAR',
                    'constraint' => 30,
                    'default' => '',
                ],
                'proyecto' => [
                    'type' => 'VARCHAR',
                    'constraint' => 40,
                    'default' => '',
                ],
                'usoCFDI' => [
                    'type' => 'VARCHAR',
                    'constraint' => 15,
                    'default' => 'G03',
                ],
                'baseType' => [
                    'type' => 'INT',
                    'constraint' => 11,
                    'null' => true, // 1470000113 = OPRQ, 540000006 = OPQT
                ],
                'baseEntry' => [
                    'type' => 'INT',
                    'constraint' => 11,
                    'null' => true,
                ],
                'baseDocNum' => [
                    'type' => 'VARCHAR',
                    'constraint' => 50,
                    'default' => '',
                ],
                'porcIva' => [
                    'type' => 'DECIMAL',
                    'constraint' => '10,4',
                    'default' => 16.0000,
                ],
                'descuentoPrcnt' => [
                    'type' => 'DECIMAL',
                    'constraint' => '10,4',
                    'default' => 0.0000,
                ],
                'descuentoSum' => [
                    'type' => 'DECIMAL',
                    'constraint' => '18,4',
                    'default' => 0.0000,
                ],
                'neto' => [
                    'type' => 'DECIMAL',
                    'constraint' => '18,4',
                    'default' => 0.0000,
                ],
                'impuesto' => [
                    'type' => 'DECIMAL',
                    'constraint' => '18,4',
                    'default' => 0.0000,
                ],
                'total' => [
                    'type' => 'DECIMAL',
                    'constraint' => '18,4',
                    'default' => 0.0000,
                ],
                'observaciones' => [
                    'type' => 'TEXT',
                    'null' => true,
                ],
                'productos' => [
                    'type' => 'LONGTEXT',
                    'null' => true,
                ],
                'UUID' => [
                    'type' => 'VARCHAR',
                    'constraint' => 64,
                ],
                'status' => [
                    'type' => 'VARCHAR',
                    'constraint' => 10,
                    'default' => 'BOR', // BOR, ABI, ENT, FAC, CER, CAN
                ],
                'sapSynced' => [
                    'type' => 'TINYINT',
                    'constraint' => 1,
                    'default' => 0,
                ],
                'sapDocEntry' => [
                    'type' => 'INT',
                    'constraint' => 11,
                    'default' => 0,
                ],
                'sapDocNum' => [
                    'type' => 'INT',
                    'constraint' => 11,
                    'default' => 0,
                ],
                'mailSent' => [
                    'type' => 'TINYINT',
                    'constraint' => 1,
                    'default' => 0,
                ],
                'lastMailSentAt' => [
                    'type' => 'DATETIME',
                    'null' => true,
                ],
                'created_by' => [
                    'type' => 'INT',
                    'constraint' => 11,
                    'null' => true,
                ],
                'updated_by' => [
                    'type' => 'INT',
                    'constraint' => 11,
                    'null' => true,
                ],
                'created_at' => [
                    'type' => 'DATETIME',
                    'null' => true,
                ],
                'updated_at' => [
                    'type' => 'DATETIME',
                    'null' => true,
                ],
                'deleted_at' => [
                    'type' => 'DATETIME',
                    'null' => true,
                ],
            ]);

            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey('UUID');
            $this->forge->addKey(['idEmpresa', 'idSucursal']);
            $this->forge->addKey(['sapSynced', 'sapDocEntry']);
            $this->forge->addKey('cardCode');
            $this->forge->addKey('fecha');
            $this->forge->createTable('purchase_orders_sap', true);
        }

        // =====================================================================
        // 2. BITÁCORA DE EVENTOS, CAMBIOS Y ENVÍOS DE CORREO (WEB Y SAP NATIVO)
        // =====================================================================
        if (!$this->db->tableExists('purchase_orders_sap_logs')) {
            $this->forge->addField([
                'id' => [
                    'type' => 'BIGINT',
                    'constraint' => 20,
                    'unsigned' => true,
                    'auto_increment' => true,
                ],
                'idOrder' => [
                    'type' => 'BIGINT',
                    'constraint' => 20,
                    'unsigned' => true,
                    'default' => 0,
                ],
                'uuidOrder' => [
                    'type' => 'VARCHAR',
                    'constraint' => 64,
                    'null' => true,
                ],
                'idEmpresa' => [
                    'type' => 'INT',
                    'constraint' => 11,
                    'default' => 1,
                ],
                'sapDocEntry' => [
                    'type' => 'INT',
                    'constraint' => 11,
                    'default' => 0,
                ],
                'sapDocNum' => [
                    'type' => 'INT',
                    'constraint' => 11,
                    'default' => 0,
                ],
                'action' => [
                    'type' => 'VARCHAR',
                    'constraint' => 40,
                    'default' => 'INFO',
                ],
                'description' => [
                    'type' => 'TEXT',
                    'null' => true,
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
                    'type' => 'INT',
                    'constraint' => 11,
                    'null' => true,
                ],
                'username' => [
                    'type' => 'VARCHAR',
                    'constraint' => 100,
                    'default' => '',
                ],
                'ip_address' => [
                    'type' => 'VARCHAR',
                    'constraint' => 45,
                    'default' => '',
                ],
                'created_at' => [
                    'type' => 'DATETIME',
                    'null' => true,
                ],
            ]);

            $this->forge->addKey('id', true);
            $this->forge->addKey('idOrder');
            $this->forge->addKey(['idEmpresa', 'sapDocEntry']);
            $this->forge->addKey('action');
            $this->forge->createTable('purchase_orders_sap_logs', true);
        }
    }

    public function down() {
        $this->forge->dropTable('purchase_orders_sap_logs', true);
        $this->forge->dropTable('purchase_orders_sap', true);
    }
}