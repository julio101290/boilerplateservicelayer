<?php

namespace julio101290\boilerplateservicelayer\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateDeliveriesSapTables extends Migration {

    public function up() {
        // =====================================================================
        // TABLA PRINCIPAL: deliveries_sap (ODLN - ObjType 15)
        // =====================================================================
        $this->forge->addField([
            'id' => [
                'type' => 'INT',
                'constraint' => 11,
                'unsigned' => true,
                'auto_increment' => true,
            ],
            'UUID' => [
                'type' => 'VARCHAR',
                'constraint' => 36,
            ],
            'idEmpresa' => [
                'type' => 'INT',
                'constraint' => 11,
                'default' => 0,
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
            'deliveryType' => [
                'type' => 'VARCHAR',
                'constraint' => 20,
                'default' => 'GENERAL', // CONCRETO | BASE | GENERAL
            ],
            'sapObjType' => [
                'type' => 'INT',
                'constraint' => 11,
                'default' => 15,
            ],
            'seriesSAP' => [
                'type' => 'INT',
                'constraint' => 11,
                'null' => true,
            ],
            'seriesName' => [
                'type' => 'VARCHAR',
                'constraint' => 50,
                'null' => true,
            ],
            'codigo' => [
                'type' => 'INT',
                'constraint' => 11,
                'default' => 0,
            ],
            'folioInterno' => [
                'type' => 'VARCHAR',
                'constraint' => 20,
                'default' => '0',
            ],
            'tipoVenta' => [
                'type' => 'VARCHAR',
                'constraint' => 5,
                'default' => 'C', // C=Cliente, I=Interno, E=Externo
            ],
            'whsCode' => [
                'type' => 'VARCHAR',
                'constraint' => 20,
                'null' => true,
            ],
            'idPriceList' => [
                'type' => 'INT',
                'constraint' => 11,
                'default' => 0,
            ],
            'namePriceList' => [
                'type' => 'VARCHAR',
                'constraint' => 50,
                'null' => true,
            ],
            'idVendedor' => [
                'type' => 'INT',
                'constraint' => 11,
                'default' => 0,
            ],
            'nombreVendedor' => [
                'type' => 'VARCHAR',
                'constraint' => 120,
                'null' => true,
            ],
            'slpCodeSAP' => [
                'type' => 'INT',
                'constraint' => 11,
                'null' => true,
            ],
            'ownerCodeSAP' => [
                'type' => 'INT',
                'constraint' => 11,
                'null' => true,
            ],
            'cardCode' => [
                'type' => 'VARCHAR',
                'constraint' => 50,
            ],
            'cardName' => [
                'type' => 'VARCHAR',
                'constraint' => 200,
                'null' => true,
            ],
            'rfc' => [
                'type' => 'VARCHAR',
                'constraint' => 30,
                'null' => true,
            ],
            'cntctCode' => [
                'type' => 'INT',
                'constraint' => 11,
                'null' => true,
            ],
            'numAtCard' => [
                'type' => 'VARCHAR',
                'constraint' => 100,
                'null' => true,
            ],
            'moneda' => [
                'type' => 'VARCHAR',
                'constraint' => 10,
                'default' => 'MXP',
            ],
            'tipoCambio' => [
                'type' => 'DECIMAL',
                'constraint' => '16,6',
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
            'horaSalida' => [
                'type' => 'VARCHAR',
                'constraint' => 10,
                'null' => true,
            ],
            'proyecto' => [
                'type' => 'VARCHAR',
                'constraint' => 50,
                'null' => true,
            ],
            'payToCode' => [
                'type' => 'VARCHAR',
                'constraint' => 80,
                'null' => true,
            ],
            'shipToCode' => [
                'type' => 'VARCHAR',
                'constraint' => 80,
                'null' => true,
            ],
            // Operación logística / Concreto (ODLN UDFs)
            'activoF' => [
                'type' => 'VARCHAR',
                'constraint' => 50,
                'null' => true, // U_ActivoF (Equipo Remi)
            ],
            'nombreOlla' => [
                'type' => 'VARCHAR',
                'constraint' => 60,
                'null' => true, // U_NombreOlla
            ],
            'chofer' => [
                'type' => 'INT',
                'constraint' => 11,
                'null' => true, // U_Chofer (empID)
            ],
            'nombreChofer' => [
                'type' => 'VARCHAR',
                'constraint' => 120,
                'null' => true,
            ],
            'bomba' => [
                'type' => 'VARCHAR',
                'constraint' => 50,
                'null' => true, // U_Bomba
            ],
            'empBomba' => [
                'type' => 'INT',
                'constraint' => 11,
                'null' => true, // U_EmpBomba
            ],
            'empBombaName' => [
                'type' => 'VARCHAR',
                'constraint' => 80,
                'null' => true, // U_EmpBombaName
            ],
            'autorizador' => [
                'type' => 'INT',
                'constraint' => 11,
                'null' => true, // U_Autorizador
            ],
            'nombreAutorizador' => [
                'type' => 'VARCHAR',
                'constraint' => 80,
                'null' => true, // U_NombreEmpleado
            ],
            'authorized' => [
                'type' => 'VARCHAR',
                'constraint' => 5,
                'default' => 'U', // U_Authorized (U/Y/N)
            ],
            'placa' => [
                'type' => 'VARCHAR',
                'constraint' => 20,
                'null' => true, // U_Placa
            ],
            'vehiculo' => [
                'type' => 'VARCHAR',
                'constraint' => 100,
                'null' => true, // U_Vehiculo
            ],
            'conductor' => [
                'type' => 'VARCHAR',
                'constraint' => 80,
                'null' => true, // U_Conductor
            ],
            'reveni' => [
                'type' => 'VARCHAR',
                'constraint' => 40,
                'null' => true, // U_Reveni
            ],
            'gravaMM' => [
                'type' => 'VARCHAR',
                'constraint' => 50,
                'null' => true, // U_GravaMM
            ],
            'resistencia' => [
                'type' => 'VARCHAR',
                'constraint' => 40,
                'null' => true, // U_Resistencia
            ],
            'quantityC' => [
                'type' => 'DECIMAL',
                'constraint' => '16,4',
                'null' => true, // U_QuantityC
            ],
            'aceptaDesv' => [
                'type' => 'VARCHAR',
                'constraint' => 2,
                'default' => 'N', // U_AceptaDesv (N/Y)
            ],
            'cancelarFlag' => [
                'type' => 'VARCHAR',
                'constraint' => 2,
                'default' => 'N', // U_Cancelar (N/Y)
            ],
            // Vínculo Producción (Concreto -> OWOR)
            'docEntryOF' => [
                'type' => 'INT',
                'constraint' => 11,
                'null' => true, // U_DocEntryOF
            ],
            'docNumOF' => [
                'type' => 'INT',
                'constraint' => 11,
                'null' => true,
            ],
            'ofStatus' => [
                'type' => 'VARCHAR',
                'constraint' => 20,
                'null' => true,
            ],
            // Vínculo Vales (Base Triturada -> @VALESINFO)
            'jsonVales' => [
                'type' => 'TEXT',
                'null' => true, // U_JsonVales: ["26","29"]
            ],
            'vale' => [
                'type' => 'INT',
                'constraint' => 11,
                'null' => true, // U_Vale
            ],
            'valeUsado' => [
                'type' => 'INT',
                'constraint' => 11,
                'null' => true, // U_ValeUsado
            ],
            'docEntryOV' => [
                'type' => 'INT',
                'constraint' => 11,
                'null' => true, // U_DocEntryOV
            ],
            // Documento Base (ORDR=17, OINV Reserva=13, OQUT=23)
            'baseType' => [
                'type' => 'INT',
                'constraint' => 11,
                'null' => true,
            ],
            'baseEntry' => [
                'type' => 'INT',
                'constraint' => 11,
                'null' => true,
            ],
            'baseDocNum' => [
                'type' => 'VARCHAR',
                'constraint' => 30,
                'null' => true,
            ],
            // Totales y Partidas
            'porcIva' => [
                'type' => 'DECIMAL',
                'constraint' => '8,2',
                'default' => 16.00,
            ],
            'descuentoPrcnt' => [
                'type' => 'DECIMAL',
                'constraint' => '10,4',
                'default' => 0.0000,
            ],
            'descuentoSum' => [
                'type' => 'DECIMAL',
                'constraint' => '16,2',
                'default' => 0.00,
            ],
            'neto' => [
                'type' => 'DECIMAL',
                'constraint' => '16,2',
                'default' => 0.00,
            ],
            'impuesto' => [
                'type' => 'DECIMAL',
                'constraint' => '16,2',
                'default' => 0.00,
            ],
            'total' => [
                'type' => 'DECIMAL',
                'constraint' => '16,2',
                'default' => 0.00,
            ],
            'observaciones' => [
                'type' => 'TEXT',
                'null' => true,
            ],
            'productos' => [
                'type' => 'LONGTEXT',
                'null' => true,
            ],
            // Control de Impresión y Sincronización SAP
            'numImpresion' => [
                'type' => 'INT',
                'constraint' => 11,
                'default' => 0, // U_NumImpresion
            ],
            'status' => [
                'type' => 'VARCHAR',
                'constraint' => 10,
                'default' => 'BOR', // BOR | ABI | CER | CAN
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
        $this->forge->addKey('docEntryOF');
        $this->forge->addKey('cardCode');
        $this->forge->addKey('fecha');
        $this->forge->createTable('deliveries_sap', true);

        // =====================================================================
        // TABLA DE LOGS: deliveries_sap_logs
        // =====================================================================
        $this->forge->addField([
            'id' => [
                'type' => 'INT',
                'constraint' => 11,
                'unsigned' => true,
                'auto_increment' => true,
            ],
            'idDelivery' => [
                'type' => 'INT',
                'constraint' => 11,
                'unsigned' => true,
            ],
            'uuidDelivery' => [
                'type' => 'VARCHAR',
                'constraint' => 36,
                'null' => true,
            ],
            'sapObjType' => [
                'type' => 'INT',
                'constraint' => 11,
                'default' => 15,
            ],
            'sapDocEntry' => [
                'type' => 'INT',
                'constraint' => 11,
                'null' => true,
            ],
            'sapDocNum' => [
                'type' => 'INT',
                'constraint' => 11,
                'null' => true,
            ],
            'action' => [
                'type' => 'VARCHAR',
                'constraint' => 40,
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
                'constraint' => 80,
                'null' => true,
            ],
            'ip_address' => [
                'type' => 'VARCHAR',
                'constraint' => 45,
                'null' => true,
            ],
            'created_at' => [
                'type' => 'DATETIME',
                'null' => true,
            ],
        ]);

        $this->forge->addKey('id', true);
        $this->forge->addKey('idDelivery');
        $this->forge->addKey('action');
        $this->forge->createTable('deliveries_sap_logs', true);
    }

    public function down() {
        $this->forge->dropTable('deliveries_sap_logs', true);
        $this->forge->dropTable('deliveries_sap', true);
    }
}
