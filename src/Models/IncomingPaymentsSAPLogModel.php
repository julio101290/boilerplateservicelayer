<?php

namespace julio101290\boilerplateservicelayer\Models;

use CodeIgniter\Model;

class IncomingPaymentsSAPLogModel extends Model
{
    protected $table            = 'incoming_payments_sap_log';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useTimestamps    = false;

    protected $allowedFields = [
        'idPayment',
        'uuidPayment',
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

    public function record(array $entry): void
    {
        try {
            $request = service('request');
            $user    = function_exists('user') ? user() : null;

            $this->insert([
                'idPayment'    => (int) ($entry['idPayment'] ?? 0),
                'uuidPayment'  => $entry['uuidPayment'] ?? null,
                'sapDocEntry'  => isset($entry['sapDocEntry']) ? (int) $entry['sapDocEntry'] : null,
                'sapDocNum'    => isset($entry['sapDocNum']) ? (int) $entry['sapDocNum'] : null,
                'action'       => strtoupper(trim((string) ($entry['action'] ?? 'INFO'))),
                'description'  => (string) ($entry['description'] ?? ''),
                'changes_json' => !empty($entry['changes']) ? json_encode($entry['changes'], JSON_UNESCAPED_UNICODE) : null,
                'payload_json' => !empty($entry['payload']) ? json_encode($entry['payload'], JSON_UNESCAPED_UNICODE) : null,
                'user_id'      => $user ? (int) $user->id : null,
                'username'     => $user ? (string) $user->username : 'system',
                'ip_address'   => $request ? $request->getIPAddress() : null,
                'created_at'   => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            log_message('error', 'IncomingPaymentsSAPLogModel::record -> ' . $e->getMessage());
        }
    }
}