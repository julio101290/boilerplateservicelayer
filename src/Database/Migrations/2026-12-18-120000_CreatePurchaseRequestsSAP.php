<?php

namespace julio101290\boilerplateservicelayer\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreatePurchaseRequestsSAP extends Migration
{
    public function up()
    {
        // Tabla principal de Requisiciones / Solicitudes de Compra Web (OPRQ)
        $this->forge->addField([
            'id'                => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'idEmpresa'         => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'idSucursal'        => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'bplIdSAP'          => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'seriesSAP'         => ['type' => 'INT', 'constraint' => 11, 'null' => true],
            'seriesName'        => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
            'codigo'            => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'docType'           => ['type' => 'CHAR', 'constraint' => 1, 'default' => 'I'], // I=Artículo, S=Servicio
            'reqType'           => ['type' => 'INT', 'constraint' => 11, 'default' => 12], // 12=Usuario, 171=Empleado
            'requesterCode'     => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => true],
            'requesterName'     => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
            'departmentCode'    => ['type' => 'INT', 'constraint' => 11, 'null' => true],
            'departmentName'    => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
            'notifyEmail'       => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'requesterEmail'    => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
            'whsCode'           => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
            'folioEntTaller'    => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => true],
            'idSolicitanteWeb'  => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'ownerCodeSAP'      => ['type' => 'INT', 'constraint' => 11, 'null' => true],
            'autorizadorUserId' => ['type' => 'INT', 'constraint' => 11, 'null' => true],
            'nombreAutorizador' => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'authorizedStatus'  => ['type' => 'CHAR', 'constraint' => 1, 'default' => 'U'], // U, Y, N
            'authorizedComment' => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
            'authorized_by'     => ['type' => 'INT', 'constraint' => 11, 'null' => true],
            'authorized_at'     => ['type' => 'DATETIME', 'null' => true],
            'moneda'            => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => 'MXP'],
            'tipoCambio'        => ['type' => 'DECIMAL', 'constraint' => '18,4', 'default' => 1.0000],
            'fecha'             => ['type' => 'DATE', 'null' => true],        // DocDate (Contabilización)
            'fechaValidoHasta'  => ['type' => 'DATE', 'null' => true],        // DocDueDate (Válido hasta)
            'fechaDocumento'    => ['type' => 'DATE', 'null' => true],        // TaxDate (Fecha documento)
            'fechaNecesaria'    => ['type' => 'DATE', 'null' => true],        // ReqDate / RequriedDate
            'proyecto'          => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => true],
            'porcIva'           => ['type' => 'DECIMAL', 'constraint' => '8,2', 'default' => 16.00],
            'neto'              => ['type' => 'DECIMAL', 'constraint' => '18,2', 'default' => 0.00],
            'impuesto'          => ['type' => 'DECIMAL', 'constraint' => '18,2', 'default' => 0.00],
            'total'             => ['type' => 'DECIMAL', 'constraint' => '18,2', 'default' => 0.00],
            'observaciones'     => ['type' => 'TEXT', 'null' => true],
            'productos'         => ['type' => 'LONGTEXT', 'null' => true],
            'UUID'              => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
            'status'            => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => 'BOR'], // BOR, ABI, COT, ODC, CER, CAN
            'sapSynced'         => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'sapDocEntry'       => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'sapDocNum'         => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'created_by'        => ['type' => 'INT', 'constraint' => 11, 'null' => true],
            'updated_by'        => ['type' => 'INT', 'constraint' => 11, 'null' => true],
            'created_at'        => ['type' => 'DATETIME', 'null' => true],
            'updated_at'        => ['type' => 'DATETIME', 'null' => true],
            'deleted_at'        => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);$this->forge->addKey('UUID');
        $this->forge->addKey(['idEmpresa', 'sapDocEntry']);$this->forge->createTable('purchase_requests_sap', true);

        // Bitácora de eventos de Requisiciones Web / SAP
        $this->forge->addField([
            'id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'idRequest'    => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'uuidRequest'  => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
            'idEmpresa'    => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'sapDocEntry'  => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'sapDocNum'    => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'action'       => ['type' => 'VARCHAR', 'constraint' => 40, 'default' => 'INFO'],
            'description'  => ['type' => 'TEXT', 'null' => true],
            'changes_json' => ['type' => 'LONGTEXT', 'null' => true],
            'payload_json' => ['type' => 'LONGTEXT', 'null' => true],
            'user_id'      => ['type' => 'INT', 'constraint' => 11, 'null' => true],
            'username'     => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
            'created_at'   => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);$this->forge->addKey('idRequest');
        $this->forge->addKey(['idEmpresa', 'sapDocEntry']);$this->forge->createTable('purchase_requests_sap_logs', true);
    }

    public function down()
    {
        $this->forge->dropTable('purchase_requests_sap_logs', true);$this->forge->dropTable('purchase_requests_sap', true);
    }
}
