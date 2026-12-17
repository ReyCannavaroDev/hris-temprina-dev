<?php
namespace App\Cores;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Helpers\Cryptor;

/**
 * Log aktivitas user -> tabel default_activity_logs.
 * Semua method dibungkus try/catch: kalau log gagal, proses utama tetap jalan.
 */
class ActivityLog
{
    const TABLE = 'default_activity_logs';

    // kolom yang tidak pernah disimpan nilainya
    const SKIP_KEYS = [
        'password', 'old_password', 'new_password', 'password_confirmation',
        'token', 'access_token', 'remember_token', 'token_fcm',
        'foto', 'photo', 'image', 'gambar', 'file', 'signature', 'ttd',
        'created_at', 'updated_at', 'last_editor_id', 'creator_id',
    ];
    const MAX_VALUE_LEN = 500;

    /** Tulis satu baris log. */
    public static function write(array $data)
    {
        try {
            $req  = app('request');
            $user = null;
            try { $user = auth()->user(); } catch (\Throwable $e) {}

            $row = [
                'created_at'  => date('Y-m-d H:i:s'),
                'user_id'     => $data['user_id']   ?? ($user->id ?? null),
                'user_name'   => self::cut($data['user_name'] ?? ($user->name ?? null), 100),
                'm_kary_id'   => $data['m_kary_id'] ?? ($user->m_kary_id ?? null),
                'aksi'        => self::cut($data['aksi'] ?? 'lainnya', 50),
                'modul'       => self::cut($data['modul'] ?? null, 100),
                'data_id'     => (isset($data['data_id']) && is_numeric($data['data_id'])) ? (int) $data['data_id'] : null,
                'keterangan'  => $data['keterangan'] ?? null,
                'metode'      => $req->method(),
                'endpoint'    => self::cut('/' . ltrim($req->path(), '/'), 255),
                'ip'          => self::cut(self::clientIp($req), 45),
                'user_agent'  => self::cut($req->userAgent(), 255),
                'sumber'      => $data['sumber'] ?? ($req->header('Source') === 'mobile' ? 'mobile' : 'web'),
                'status_http' => $data['status_http'] ?? null,
                'berhasil'    => $data['berhasil'] ?? null,
                'perubahan'   => !empty($data['perubahan']) ? json_encode($data['perubahan'], JSON_UNESCAPED_UNICODE) : null,
            ];
            DB::table(self::TABLE)->insert($row);
        } catch (\Throwable $e) {
            // sengaja diabaikan
        }
    }

    /** Dipanggil dari App\Cores\Middleware untuk setiap request API. */
    public static function handle(Request $request, \Closure $next)
    {
        $method = strtoupper($request->method());
        if (!in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'])) {
            return $next($request);
        }

        $ctx = null;
        try { $ctx = self::context($request, $method); } catch (\Throwable $e) {}

        $response = $next($request);

        try {
            if ($ctx) self::afterRequest($ctx, $response);
        } catch (\Throwable $e) {}

        return $response;
    }

    private static function context(Request $request, $method)
    {
        $params = (array) (@$request->route()[2] ?? []);
        $model  = $params['modelname'] ?? $params['name'] ?? null;
        $id     = $params['id'] ?? null;
        if (!empty($params['detailmodelname'])) { $model = $params['detailmodelname']; $id = $params['detailid'] ?? null; }
        if (!empty($params['subdetailmodelname'])) { $model = $params['subdetailmodelname']; $id = $params['subdetailid'] ?? null; }

        $ctx = ['model' => $model, 'raw_id' => $id, 'id' => null, 'custom' => null, 'table' => null, 'old' => null];

        if ($id !== null && $id !== '') {
            if (is_numeric($id)) {
                $ctx['id'] = (int) $id;
            } else {
                $dec = null;
                try { $dec = (new Cryptor)->decrypt($id, true); } catch (\Throwable $e) {}
                if (is_numeric($dec)) $ctx['id'] = (int) $dec;
                else $ctx['custom'] = $id;   // fungsi custom, mis. presensi_absensi/checkin
            }
        }

        if ($model && $ctx['id'] && in_array($method, ['PUT', 'PATCH', 'DELETE'])) {
            $ctx['table'] = self::tableOf($model);
            if ($ctx['table']) {
                $old = DB::table($ctx['table'])->where('id', $ctx['id'])->first();
                $ctx['old'] = $old ? (array) $old : null;
                // tabel detail (mis. m_kary_d_lokasi) yang ikut dikirim di form / ikut terhapus
                $ctx['details'] = [];
                foreach (self::detailsOf($model, $ctx['table']) as $name => $info) {
                    if ($method !== 'DELETE' && !$request->has($name)) continue;
                    try {
                        $rows = DB::table($info['table'])->where($info['fk'], $ctx['id'])->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();
                        $ctx['details'][$name] = $info + ['old' => $rows];
                    } catch (\Throwable $e) {}
                }
            }
        }
        $ctx['method'] = $method;
        return $ctx;
    }

    private static function afterRequest(array $ctx, $response)
    {
        $status = method_exists($response, 'getStatusCode') ? $response->getStatusCode() : null;
        $ok     = $status !== null ? ($status >= 200 && $status < 300) : null;
        $body   = null;
        if (method_exists($response, 'getContent')) {
            $content = $response->getContent();
            if (is_string($content) && strlen($content) < 200000) $body = json_decode($content, true);
        }

        $method = $ctx['method'];
        $dataId = $ctx['id'];
        $perubahan = null;

        if ($ctx['custom']) {
            $aksi = $ctx['custom'];
        } elseif ($method === 'POST') {
            $aksi = 'tambah';
            if (!$dataId && is_array($body) && isset($body['id']) && is_numeric($body['id'])) $dataId = (int) $body['id'];
        } elseif ($method === 'DELETE') {
            $aksi = 'hapus';
            if ($ok && $ctx['old']) {
                $perubahan = [];
                foreach (self::clean($ctx['old']) as $k => $v) $perubahan[$k] = [$v, null];
                foreach ($ctx['details'] ?? [] as $name => $d) {
                    if ($d['old']) $perubahan[$name] = ['dihapus' => self::detailRows($d['old'], $d['fk'])];
                }
            }
        } else {
            $aksi = 'ubah';
            if ($ok && $ctx['old'] && $ctx['table']) {
                $new = DB::table($ctx['table'])->where('id', $ctx['id'])->first();
                if ($new) $perubahan = self::diff($ctx['old'], (array) $new);
                foreach ($ctx['details'] ?? [] as $name => $d) {
                    try {
                        $rows = DB::table($d['table'])->where($d['fk'], $ctx['id'])->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();
                        $dd = self::diffDetail($d['old'], $rows, $d['fk']);
                        if ($dd) { $perubahan = $perubahan ?: []; $perubahan[$name] = $dd; }
                    } catch (\Throwable $e) {}
                }
            }
        }

        $ket = null;
        if (!$ok && is_array($body)) {
            $msg = $body['message'] ?? null;
            if (is_string($msg)) $ket = self::cut($msg, 500);
        }

        self::write([
            'aksi'        => $aksi,
            'modul'       => $ctx['model'],
            'data_id'     => $dataId,
            'status_http' => $status,
            'berhasil'    => $ok,
            'perubahan'   => $perubahan,
            'keterangan'  => $ket,
        ]);
    }

    private static function tableOf($model)
    {
        try {
            $cls = "App\\Models\\CustomModels\\$model";
            if (class_exists($cls)) return (new $cls)->getTable();
        } catch (\Throwable $e) {}
        return null;
    }

    /** Daftar tabel detail model: [nama => ['table'=>..., 'fk'=>...]], FK ditentukan sama seperti ApiFixedController. */
    private static function detailsOf($model, $parentTable)
    {
        $out = [];
        try {
            $cls = "App\\Models\\CustomModels\\$model";
            if (!class_exists($cls)) return $out;
            foreach ((array) ((new $cls)->details ?? []) as $detail) {
                $parts = explode('.', $detail);
                $name  = count($parts) > 1 ? $parts[1] : $detail;
                $dcls  = "App\\Models\\CustomModels\\$name";
                if (!class_exists($dcls)) continue;
                $child = new $dcls;
                $cols  = (array) ($child->columns ?? []);
                $fk    = null;
                if (in_array($parentTable . '_id', $cols)) {
                    $fk = $parentTable . '_id';
                } else {
                    foreach ((array) ($child->joins ?? []) as $j) {
                        $p = explode('=', $j);
                        if ($p[0] == $parentTable . '.id' && isset($p[1])) { $fk = $p[1]; break; }
                    }
                }
                if (!$fk) continue;
                if (strpos($fk, '.') !== false) $fk = substr($fk, strrpos($fk, '.') + 1);
                $out[$name] = ['table' => $child->getTable(), 'fk' => $fk];
            }
        } catch (\Throwable $e) {}
        return $out;
    }

    /** Baris detail tanpa id/fk/kolom sistem. */
    private static function detailRows(array $rows, $fk)
    {
        $out = [];
        foreach ($rows as $r) {
            $c = self::clean($r);
            unset($c['id'], $c[$fk]);
            $out[] = $c;
        }
        return $out;
    }

    /** Bandingkan isi detail sebelum/sesudah (berdasarkan isi, karena detail sering dihapus lalu dibuat ulang). */
    private static function diffDetail(array $old, array $new, $fk)
    {
        $sig = fn ($r) => json_encode($r);
        $o = self::detailRows($old, $fk);
        $n = self::detailRows($new, $fk);
        $oc = []; foreach ($o as $r) { $oc[$sig($r)][] = $r; }
        $ditambah = [];
        foreach ($n as $r) {
            $k = $sig($r);
            if (!empty($oc[$k])) { array_pop($oc[$k]); } else { $ditambah[] = $r; }
        }
        $dihapus = [];
        foreach ($oc as $list) foreach ($list as $r) $dihapus[] = $r;
        $res = [];
        if ($ditambah) $res['ditambah'] = $ditambah;
        if ($dihapus)  $res['dihapus']  = $dihapus;
        return $res ?: null;
    }

    private static function clean(array $row)
    {
        $out = [];
        foreach ($row as $k => $v) {
            if (in_array(strtolower($k), self::SKIP_KEYS)) continue;
            if (is_string($v) && strlen($v) > self::MAX_VALUE_LEN) $v = '[panjang ' . strlen($v) . ' karakter]';
            $out[$k] = $v;
        }
        return $out;
    }

    private static function diff(array $old, array $new)
    {
        $old = self::clean($old);
        $new = self::clean($new);
        $out = [];
        foreach ($new as $k => $v) {
            $o = array_key_exists($k, $old) ? $old[$k] : null;
            if ((string) $o !== (string) $v) $out[$k] = [$o, $v];
        }
        return $out ?: null;
    }

    public static function clientIp($req)
    {
        $xff = $req->header('X-Forwarded-For');
        if ($xff) return trim(explode(',', $xff)[0]);
        return $req->header('CF-Connecting-IP') ?: $req->header('X-Real-IP') ?: $req->ip();
    }

    private static function cut($v, $len)
    {
        if ($v === null) return null;
        $v = (string) $v;
        return mb_strlen($v) > $len ? mb_substr($v, 0, $len) : $v;
    }
}
