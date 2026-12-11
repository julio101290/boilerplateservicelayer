<?php

namespace julio101290\boilerplateservicelayer\Models;

use CodeIgniter\Model;
use Throwable;

class DeliveriesSAPLogModel extends Model
{
    protected $table            = 'deliveries_sap_logs';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;

    protected $allowedFields = [
        'idDelivery',
        'uuidDelivery',
        'sapObjType',
        'sapDocEntry',
        'sapDocNum',
        'action',
        'description',
        'changes_json',
        'payload_json',
        'user_id',
        'username',
        'ip_address',
        'created_at',
    ];

    protected $useTimestamps = false;

    /**
     * Registra un evento en la bitácora del documento de entrega.
     */
    public function record(array $data): void
    {
        try {
            $req = \Config\Services::request();
            $u   = function_exists('user') ? user() : null;

            $insert = [
                'idDelivery'   => (int) ($data['idDelivery'] ?? 0),
                'uuidDelivery' => $data['uuidDelivery'] ?? null,
                'sapObjType'   => (int) ($data['sapObjType'] ?? 15),
                'sapDocEntry'  => isset($data['sapDocEntry']) ? (int) $data['sapDocEntry'] : null,
                'sapDocNum'    => isset($data['sapDocNum']) ? (int) $data['sapDocNum'] : null,
                'action'       => strtoupper(trim((string) ($data['action'] ?? 'EVENT'))),
                'description'  => (string) ($data['description'] ?? ''),
                'changes_json' => !empty($data['changes']) ? json_encode($data['changes'], JSON_UNESCAPED_UNICODE) : null,
                'payload_json' => !empty($data['payload']) ? json_encode($data['payload'], JSON_UNESCAPED_UNICODE) : null,
                'user_id'      => $u ? (int) $u->id : null,
                'username'     => $u ? (string) $u->username : 'system',
                'ip_address'   => method_exists($req, 'getIPAddress') ? (string) $req->getIPAddress() : '',
                'created_at'   => date('Y-m-d H:i:s'),
            ];

            $this->insert($insert);
        } catch (Throwable $ignore) {
            log_message('error', 'DeliveriesSAPLogModel::record -> ' . $ignore->getMessage());
        }
    }
}