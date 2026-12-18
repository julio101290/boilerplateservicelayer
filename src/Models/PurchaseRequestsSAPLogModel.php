<?php

namespace julio101290\boilerplateservicelayer\Models;

use CodeIgniter\Model;

class PurchaseRequestsSAPLogModel extends Model
{
    protected $table            = 'purchase_requests_sap_logs';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = false;
    protected $allowedFields    = [
        'idRequest',
        'uuidRequest',
        'idEmpresa',
        'sapDocEntry',
        'sapDocNum',
        'action',
        'description',
        'changes_json',
        'payload_json',
        'user_id',
        'username',
        'created_at',
    ];

    public function record(array $data): void
    {
        $u = function_exists('user') ? user() : null;

        $this->insert([
            'idRequest'    => (int) ($data['idRequest'] ?? 0), 'uuidRequest'  =>$data['uuidRequest'] ?? null,
            'idEmpresa'    => (int) ($data['idEmpresa'] ?? 1), 'sapDocEntry'  => (int) ($data['sapDocEntry'] ?? 0),
            'sapDocNum'    => (int) ($data['sapDocNum'] ?? 0), 'action'       => strtoupper((string) ($data['action'] ?? 'INFO')),
            'description'  => (string) ($data['description'] ?? ''),
            'changes_json' => isset($data['changes']) ? json_encode($data['changes'], JSON_UNESCAPED_UNICODE) : null,
            'payload_json' => isset($data['payload']) ? json_encode($data['payload'], JSON_UNESCAPED_UNICODE) : null,
            'user_id'      => $u ? (int) $u->id : null,
            'username'     => $u ? (string) $u->username : 'system',
            'created_at'   => date('Y-m-d H:i:s'),
        ]);
    }
}
