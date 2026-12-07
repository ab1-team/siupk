<?php

namespace App\Http\Controllers;

use App\Jobs\SendWhatsappBulk;
use App\Models\AdminInvoice;
use App\Models\AkunLevel1;
use App\Models\Kecamatan;
use App\Models\TandaTanganLaporan;
use App\Models\User;
use App\Models\Whatsapp;
use App\Utils\Pinjaman;
use App\Utils\Tanggal;
use DOMDocument;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Session;
use Yajra\DataTables\DataTables;

class SopController extends Controller
{
    public function index()
    {
        $api = rtrim(config('wagateway.url'), '/');
        $api_key = config('wagateway.key');

        $kec = Kecamatan::where('id', Session::get('lokasi'))->with('ttd', 'wa_session')->first();
        $wa = $kec->wa_session;
        $token = $wa->token ?? $kec->token;
        $instance_token = $wa->instance_token ?? null;

        $title = 'Personalisasi SOP';

        return view('sop.index')->with(compact('title', 'kec', 'api', 'token', 'api_key', 'wa', 'instance_token'));
    }

    public function delete_whatsapp_session(Request $request)
    {
        $lokasi = $request->input('lokasi', Session::get('lokasi'));

        if ($lokasi === null || $lokasi === '') {
            return response()->json([
                'success' => false,
                'deleted' => 0,
                'message' => 'Lokasi tidak ditemukan.',
            ], 422);
        }

        $wa = Whatsapp::where('lokasi', $lokasi)->first();
        if ($wa && $wa->token) {
            $api = config('wagateway.url');
            $api_key = config('wagateway.key');
            try {
                Http::withHeaders(['apikey' => $api_key])->post("{$api}/instance/logout/{$wa->token}");
                Http::withHeaders(['apikey' => $api_key])->delete("{$api}/instance/delete/{$wa->token}");
            } catch (\Exception $e) {
                Log::warning('WA gateway logout failed: ' . $e->getMessage());
            }
        }

        $deleted = Whatsapp::where('lokasi', $lokasi)->delete();

        return response()->json([
            'success' => true,
            'deleted' => $deleted,
        ]);
    }

    public function create_whatsapp_instance(Request $request)
    {
        $kec = Kecamatan::findOrFail(Session::get('lokasi'));
        $token = $this->wa_instance_name($kec);

        $api = config('wagateway.url');
        $api_key = config('wagateway.key');

        $existing = Whatsapp::where('lokasi', $kec->id)->first();

        try {
            $response = Http::timeout(30)->withHeaders(['apikey' => $api_key])
                ->post("{$api}/instance/create", [
                    'instanceName' => $token,
                    'qrcode'       => true,
                    'integration'  => 'WHATSAPP-BAILEYS',
                ]);

            // Instance sudah ada di gateway (mis. record lokal kehilangan token).
            // Jangan tampilkan error, langsung minta QR dari instance yang ada.
            if (!$response->successful() && $this->wa_instance_conflict($response)) {
                $response = Http::timeout(30)->withHeaders(['apikey' => $api_key])
                    ->get("{$api}/instance/connect/{$token}");
            }
        } catch (ConnectionException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gateway tidak merespons. Coba lagi beberapa saat.',
            ], 503);
        }

        if (!$response->successful()) {
            return response()->json([
                'success' => false,
                'message' => 'Gateway error: ' . $this->wa_error_message($response),
            ]);
        }

        $payload = $this->wa_qr_payload($response, $existing?->instance_token);
        if (!$payload['instance_token']) {
            $payload['instance_token'] = $this->fetch_wa_instance_token($api, $api_key, $token);
        }
        $this->save_wa_instance($kec, $token, $payload['instance_token']);
        $this->register_wa_webhook($api, $api_key, $token);

        return $this->wa_qr_response($payload);
    }

    public function connect_whatsapp_instance(Request $request)
    {
        $kec = Kecamatan::findOrFail(Session::get('lokasi'));

        $api = config('wagateway.url');
        $api_key = config('wagateway.key');

        $existing = Whatsapp::where('lokasi', $kec->id)->first();
        $token = $existing?->token ?: $this->wa_instance_name($kec);

        try {
            $response = Http::timeout(30)->withHeaders(['apikey' => $api_key])
                ->get("{$api}/instance/connect/{$token}");
        } catch (ConnectionException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gateway tidak merespons. Coba lagi beberapa saat.',
            ], 503);
        }

        if (!$response->successful()) {
            $message = $response->status() === 404
                ? 'Instance tidak ditemukan di gateway. Klik "Buat Instance" untuk membuat ulang.'
                : 'Gateway error: ' . $this->wa_error_message($response);

            return response()->json([
                'success' => false,
                'message' => $message,
            ]);
        }

        $payload = $this->wa_qr_payload($response, $existing?->instance_token);
        if (!$payload['instance_token']) {
            $payload['instance_token'] = $this->fetch_wa_instance_token($api, $api_key, $token);
        }
        $this->save_wa_instance($kec, $token, $payload['instance_token']);
        $this->register_wa_webhook($api, $api_key, $token);

        return $this->wa_qr_response($payload);
    }

    /**
     * Kompatibilitas route lama /pengaturan/whatsapp/init.
     */
    public function init_whatsapp_instance(Request $request)
    {
        return $this->create_whatsapp_instance($request);
    }

    private function wa_instance_name(Kecamatan $kec): string
    {
        return 'SIUPK-' . str_replace('.', '', $kec->kd_kec) . '-' . str_pad($kec->id, 4, '0', STR_PAD_LEFT);
    }

    private function wa_instance_conflict($response): bool
    {
        if ($response->status() < 400 || $response->status() >= 500) {
            return false;
        }

        $body = strtolower($response->body());

        return str_contains($body, 'already')
            || str_contains($body, 'in use')
            || str_contains($body, 'exists');
    }

    private function wa_error_message($response): string
    {
        $data = $response->json();
        $message = $data['response']['message'] ?? $data['message'] ?? null;

        if (is_array($message)) {
            $message = implode(' ', array_filter($message, 'is_string'));
        }

        return is_string($message) && $message !== ''
            ? $message
            : 'Terjadi kesalahan pada gateway (' . $response->status() . ').';
    }

    private function wa_qr_payload($response, ?string $fallbackToken = null): array
    {
        $data = $response->json() ?? [];
        $hash = $data['hash'] ?? null;

        if (is_array($hash)) {
            $hash = $hash['apikey'] ?? null;
        }

        return [
            'instance_token' => is_string($hash) && $hash !== '' ? $hash : $fallbackToken,
            'base64'        => $data['qrcode']['base64'] ?? $data['base64'] ?? null,
            'pairingCode'   => $data['qrcode']['pairingCode'] ?? $data['pairingCode'] ?? null,
        ];
    }

    private function fetch_wa_instance_token(string $api, string $apiKey, string $token): ?string
    {
        try {
            $response = Http::timeout(10)->withHeaders(['apikey' => $apiKey])
                ->get("{$api}/instance/fetchInstances", ['instanceName' => $token]);
        } catch (ConnectionException $e) {
            return null;
        }

        if (!$response->successful()) {
            return null;
        }

        $data = $response->json();
        if (!is_array($data)) {
            return null;
        }

        $item = $data[0] ?? $data;
        $instance = is_array($item) && isset($item['instance']) && is_array($item['instance'])
            ? $item['instance']
            : $item;
        $hash = $instance['apikey'] ?? $instance['token'] ?? null;

        if (is_array($hash)) {
            $hash = $hash['apikey'] ?? null;
        }

        return is_string($hash) && $hash !== '' ? $hash : null;
    }

    private function wa_qr_response(array $payload)
    {
        if (!$payload['base64'] && !$payload['pairingCode']) {
            return response()->json([
                'success' => false,
                'message' => 'QR tidak tersedia dari gateway. Coba lagi beberapa saat.',
            ]);
        }

        return response()->json([
            'success'     => true,
            'base64'      => $payload['base64'],
            'pairingCode' => $payload['pairingCode'],
        ]);
    }

    private function save_wa_instance(Kecamatan $kec, string $token, ?string $instanceToken = null): Whatsapp
    {
        $data = [
            'nama'   => $kec->nama_lembaga_sort ?? 'UPK',
            'token'  => $token,
            'status' => 'connecting',
        ];

        if ($instanceToken !== null && $instanceToken !== '') {
            $data['instance_token'] = $instanceToken;
        }

        return Whatsapp::updateOrCreate(['lokasi' => $kec->id], $data);
    }

    private function register_wa_webhook(string $api, string $apiKey, string $token): void
    {
        try {
            Http::timeout(10)->withHeaders(['apikey' => $apiKey])
                ->post("{$api}/webhook/set/{$token}", [
                    'webhook' => [
                        'enabled'         => true,
                        'url'             => url('/webhook/whatsapp'),
                        'webhookByEvents' => false,
                        'webhookBase64'   => false,
                        'events'          => ['CONNECTION_UPDATE', 'MESSAGES_UPSERT', 'SEND_MESSAGE'],
                    ],
                ]);
        } catch (\Exception $e) {
            Log::warning('WA webhook set failed (non-critical): ' . $e->getMessage());
        }
    }

    public function check_whatsapp_status(Request $request, $kec_id)
    {
        $wa = Whatsapp::where('lokasi', $kec_id)->first();
        if (!$wa || !$wa->token) {
            return response()->json(['status' => 'not_registered']);
        }

        $api = config('wagateway.url');
        $api_key = config('wagateway.key');

        try {
            $response = Http::timeout(10)->withHeaders(['apikey' => $api_key])
                ->get("{$api}/instance/connectionState/{$wa->token}");
        } catch (ConnectionException $e) {
            // Gateway tidak bisa dihubungi: pakai status terakhir yang tersimpan.
            return response()->json([
                'status' => $wa->status === 'connected' ? 'connected' : 'disconnected',
            ]);
        }

        if (!$response->successful()) {
            return response()->json([
                'status' => $wa->status === 'connected' ? 'connected' : 'disconnected',
            ]);
        }

        $state = $response->json('instance.state') ?? 'close';
        $status = $state === 'open' ? 'connected' : 'disconnected';

        if ($wa->status !== $status) {
            $wa->update(['status' => $status]);
        }

        return response()->json(['status' => $status]);
    }

    public function webhook_evolution(Request $request)
    {
        $event = $request->input('event');
        $instance = $request->input('instance');
        $data = $request->input('data', []);

        $wa = $instance ? Whatsapp::where('token', $instance)->first() : null;
        if (!$wa) {
            return response()->json(['ok' => true]);
        }

        if ($event === 'connection.update') {
            $state = $data['state'] ?? null;
            if ($state === 'open') {
                $wa->update(['status' => 'connected']);
            } elseif (in_array($state, ['close', 'connecting'])) {
                $wa->update(['status' => 'disconnected']);
            }
        }

        return response()->json(['ok' => true]);
    }

    public function send_bulk_whatsapp(Request $request)
    {
        $data = $request->validate([
            'kecamatan_id' => 'required|integer',
            'messages'     => 'required|array|min:1',
            'messages.*.to'      => 'required|string',
            'messages.*.message' => 'required|string',
        ]);

        $wa = Whatsapp::where('lokasi', $data['kecamatan_id'])->first();
        if (! $wa || ! $wa->instance_token) {
            return response()->json(['success' => false, 'message' => 'WA belum terhubung']);
        }

        SendWhatsappBulk::dispatch($wa->token, $wa->instance_token, $data['messages']);

        return response()->json(['success' => true, 'message' => 'Pesan masuk antrian']);
    }

    public function coa()
    {
        $title = "Chart Of Account (CoA)";
        $akun1 = AkunLevel1::with([
            'akun2',
            'akun2.akun3',
            'akun2.akun3.rek'
        ])->get();
        return view('sop.coa')->with(compact('title', 'akun1'));
    }

    public function lembaga(Request $request, Kecamatan $kec)
    {
        $data = $request->only([
            'nama_bumdesma',
            'nomor_badan_hukum',
            'telpon',
            'email',
            'alamat',
            'peraturan_desa',
        ]);

        $validate = Validator::make($data, [
            'nama_bumdesma' => 'required',
            'nomor_badan_hukum' => 'required',
            'telpon' => 'required',
            'email' => 'required',
            'alamat' => 'required',
            'peraturan_desa' => 'required'
        ]);

        if ($validate->fails()) {
            return response()->json($validate->errors(), Response::HTTP_MOVED_PERMANENTLY);
        }

        $calk = [
            'peraturan_desa' => $request->peraturan_desa,
            "D" => [
                "1" => [
                    "d" => [
                        "1" => 0,
                        "2" => 0,
                        "3" => 0
                    ]
                ],
                "2" => [
                    "a" => 0,
                    "b" => 0,
                    "c" => 0
                ]
            ]
        ];

        $kecamatan = Kecamatan::where('id', $kec->id)->update([
            'nama_lembaga_sort' => $data['nama_bumdesma'],
            'nama_lembaga_long' => $data['nama_bumdesma'],
            'nomor_bh' => $data['nomor_badan_hukum'],
            'telpon_kec' => $data['telpon'],
            'email_kec' => $data['email'],
            'alamat_kec' => $data['alamat'],
            'calk' => json_encode($calk),
        ]);

        Session::put('nama_lembaga', $data['nama_bumdesma']);

        return response()->json([
            'success' => true,
            'msg' => 'Identitas Lembaga Berhasil Diperbarui.',
            'nama_lembaga' => ucwords(strtolower($data['nama_bumdesma']))
        ]);
    }

    public function pengelola(Request $request, Kecamatan $kec)
    {
        $data = $request->only([
            'sebutan_pengawas',
            'sebutan_verifikator',
            'kepala_lembaga',
            'kabag_administrasi',
            'kabag_keuangan',
            'bkk_bkm'
        ]);

        $validate = Validator::make($data, [
            'sebutan_pengawas' => 'required',
            'sebutan_verifikator' => 'required',
            'kepala_lembaga' => 'required',
            'kabag_administrasi' => 'required',
            'kabag_keuangan' => 'required',
            'bkk_bkm' => 'required'
        ]);

        if ($validate->fails()) {
            return response()->json($validate->errors(), Response::HTTP_MOVED_PERMANENTLY);
        }

        $kecamatan = Kecamatan::where('id', $kec->id)->update([
            'nama_bp_long' => ucwords(strtolower($data['sebutan_pengawas'])),
            'nama_bp_sort' => ucwords(strtolower($data['sebutan_pengawas'])),
            'nama_tv_long' => ucwords(strtolower($data['sebutan_verifikator'])),
            'nama_tv_sort' => ucwords(strtolower($data['sebutan_verifikator'])),
            'sebutan_level_1' => ucwords(strtolower($data['kepala_lembaga'])),
            'sebutan_level_2' => ucwords(strtolower($data['kabag_administrasi'])),
            'sebutan_level_3' => ucwords(strtolower($data['kabag_keuangan'])),
            'disiapkan' => ucwords(strtolower($data['bkk_bkm']))
        ]);

        return response()->json([
            'success' => true,
            'msg' => 'Sebutan Pengelola Berhasil Diperbarui.',
        ]);
    }

    public function pinjaman(Request $request, Kecamatan $kec)
    {
        $data = $request->only([
            'default_jasa',
            'default_jangka',
            'pembulatan',
            'sistem'
        ]);

        $validate = Validator::make($data, [
            'default_jasa' => 'required',
            'default_jangka' => 'required',
            'pembulatan' => 'required'
        ]);

        if ($validate->fails()) {
            return response()->json($validate->errors(), Response::HTTP_MOVED_PERMANENTLY);
        }

        $data['pembulatan'] = "$data[sistem]$data[pembulatan]";
        $kecamatan = Kecamatan::where('id', $kec->id)->update([
            'def_jasa' => $data['default_jasa'],
            'def_jangka' => $data['default_jangka'],
            'pembulatan' => $data['pembulatan'],
        ]);
        return response()->json([
            'success' => true,
            'msg' => 'Sistem Pinjaman Berhasil Diperbarui.',
        ]);
    }

    public function simpanan(Request $request, Kecamatan $kec)
    {
        $data = $request->only([
            'hitung_bunga',
            'tgl_bunga',
            'min_pajak',
            'min_bunga',
            'def_pajak_bunga',
            'def_bunga',
            'def_admin',
            'def_open_rek'
        ]);

        $validate = Validator::make($data, [
            'hitung_bunga' => 'required',
            'tgl_bunga' => 'required',
            'min_pajak' => 'required',
            'min_bunga' => 'required'
        ]);

        if ($validate->fails()) {
            return response()->json($validate->errors(), Response::HTTP_MOVED_PERMANENTLY);
        }

        $kecamatan = Kecamatan::where('id', $kec->id)->update([
            'hitung_bunga'      => $data['hitung_bunga'],
            'tgl_bunga'         => $data['tgl_bunga'],
            'min_pajak'         => $data['min_pajak'],
            'min_bunga'         => $data['min_bunga'],
            'def_pajak_bunga'   => $data['def_pajak_bunga'],
            'def_bunga'         => $data['def_bunga'],
            'def_admin'         => $data['def_admin'],
            'def_open_rek'      => $data['def_open_rek'],
        ]);
        return response()->json([
            'success' => true,
            'msg' => 'Sistem Simpanan Berhasil Diperbarui.',
        ]);
    }

    public function asuransi(Request $request, Kecamatan $kec)
    {
        $data = $request->only([
            'nama_asuransi',
            'jenis_asuransi',
            'usia_maksimal',
            'presentase_premi',
        ]);

        $validate = Validator::make($data, [
            'nama_asuransi' => 'required',
            'jenis_asuransi' => 'required',
            'usia_maksimal' => 'required',
            'presentase_premi' => 'required'
        ]);

        if ($validate->fails()) {
            return response()->json($validate->errors(), Response::HTTP_MOVED_PERMANENTLY);
        }

        $kecamatan = Kecamatan::where('id', $kec->id)->update([
            'nama_asuransi_p' => $data['nama_asuransi'],
            'pengaturan_asuransi' => $data['jenis_asuransi'],
            'usia_mak' => $data['usia_maksimal'],
            'besar_premi' => $data['presentase_premi'],
        ]);
        return response()->json([
            'success' => true,
            'msg' => 'Pengaturan Asuransi Berhasil Diperbarui.',
        ]);
    }

    public function spk(Request $request, Kecamatan $kec)
    {
        $data = $request->only([
            'spk'
        ]);
        $validate = Validator::make($data, [
            'spk' => 'required'
        ]);

        if ($validate->fails()) {
            return response()->json($validate->errors(), Response::HTTP_MOVED_PERMANENTLY);
        }

        $spk = json_encode($data['spk']);

        $kecamatan = Kecamatan::where('id', $kec->id)->update([
            'redaksi_spk' => $spk
        ]);

        return response()->json([
            'success' => true,
            'msg' => 'Redaksi Dokumen SPK Berhasil Diperbarui.',
        ]);
    }

    public function logo(Request $request, Kecamatan $kec)
    {
        $data = $request->only([
            'logo_kec'
        ]);

        $validate = Validator::make($data, [
            'logo_kec' => 'required|image|mimes:jpg,png,jpeg|max:4096'
        ]);

        if ($request->file('logo_kec')->isValid()) {
            $extension = $request->file('logo_kec')->getClientOriginalExtension();

            $filename = time() . '_' . $kec->id . '_' . date('Ymd') . '.' . $extension;
            $path = $request->file('logo_kec')->storeAs('logo', $filename, 'public');

            if (Storage::exists('logo/' . $kec->logo)) {
                if ($kec->logo != '1.png') {
                    Storage::delete('logo/' . $kec->logo);
                }
            }

            $kecamatan = Kecamatan::where('id', $kec->id)->update([
                'logo' => str_replace('logo/', '', $path)
            ]);

            Session::put('logo', str_replace('logo/', '', $path));
            return response()->json([
                'success' => true,
                'msg' => 'Logo berhasil diperbarui.'
            ]);
        }

        return response()->json([
            'success' => false,
            'msg' => 'Logo gagal diperbarui'
        ]);
    }

    public function whatsapp($token)
    {
        User::where('lokasi', Session::get('lokasi'))->update([
            'ip' => $token
        ]);

        return response()->json([
            'success' => true,
            'msg' => 'Sukses'
        ]);
    }

    public function ttdPelaporan()
    {
        $title = "Pengaturan Tanda Tangan Pelaporan";
        $kec = Kecamatan::where('id', Session::get('lokasi'))->with('ttd')->first();
        $ttd = TandaTanganLaporan::where([['lokasi', Session::get('lokasi')]])->first();

        $tanggal = false;
        if ($ttd) {
            $str = strpos($ttd->tanda_tangan_pelaporan, '{tanggal}');

            if ($str !== false) {
                $tanggal = true;
            }
        }

        return view('sop.partials.ttd_pelaporan')->with(compact('title', 'kec', 'tanggal'));
    }

    public function ttdSpk()
    {
        $title = "Pengaturan Tanda Tangan SPK";
        $kec = Kecamatan::where('id', Session::get('lokasi'))->with('ttd')->first();
        $keyword = Pinjaman::keyword();

        return view('sop.partials.ttd_spk')->with(compact('title', 'kec', 'keyword'));
    }

    public function ttdSpk_i()
    {
        $title = "Pengaturan Tanda Tangan SPK";
        $kec = Kecamatan::where('id', Session::get('lokasi'))->with('ttd')->first();
        $keyword = Pinjaman::keyword();

        return view('sop.partials.ttd_spk_i')->with(compact('title', 'kec', 'keyword'));
    }
    public function simpanTtdPelaporan(Request $request)
    {
        $data = $request->only([
            'field',
            'tanda_tangan'
        ]);

        // Proses styling tabel sesuai kebutuhan
        if ($data['field'] == 'tanda_tangan_pelaporan') {
            $data['tanda_tangan'] = preg_replace('/<table[^>]*>/', '<table class="p0" border="0" width="100%" cellspacing="0" cellpadding="0" style="font-size: 11px;">', $data['tanda_tangan'], 1);
        } elseif ($data['field'] == 'tanda_tangan_spk_i') {
            $data['tanda_tangan'] = preg_replace('/<table[^>]*>/', '<table class="p0" border="0" width="100%" cellspacing="0" cellpadding="0" style="font-size: 12px;">', $data['tanda_tangan'], 1);
        } else {
            $data['tanda_tangan'] = preg_replace('/<table[^>]*>/', '<table class="p0" border="0" width="100%" cellspacing="0" cellpadding="0" style="font-size: 12px;">', $data['tanda_tangan'], 1);
        }

        // Proses tambahan untuk styling
        $data['tanda_tangan'] = preg_replace('/height:\s*[^;]+;?/', '', $data['tanda_tangan']);
        $data['tanda_tangan'] = str_replace('colgroup', 'tr', $data['tanda_tangan']);
        $data['tanda_tangan'] = preg_replace('/<col([^>]*)>/', '<td$1>&nbsp;</td>', $data['tanda_tangan']);

        // Cek apakah sudah ada data tanda tangan untuk lokasi ini
        $ttd = TandaTanganLaporan::where('lokasi', Session::get('lokasi'))->count();

        if ($ttd <= 0) {
            // Jika belum ada, buat record baru
            $insert = [
                'lokasi' => Session::get('lokasi')
            ];

            // Tentukan field yang akan diisi berdasarkan jenis tanda tangan
            switch ($data['field']) {
                case 'tanda_tangan_pelaporan':
                    $insert['tanda_tangan_spk'] = '';
                    $insert['tanda_tangan_spk_i'] = '';
                    $insert['tanda_tangan_pelaporan'] = json_encode($data['tanda_tangan']);
                    break;
                case 'tanda_tangan_spk':
                    $insert['tanda_tangan_pelaporan'] = '';
                    $insert['tanda_tangan_spk_i'] = '';
                    $insert['tanda_tangan_spk'] = json_encode($data['tanda_tangan']);
                    break;
                case 'tanda_tangan_spk_i':
                    $insert['tanda_tangan_pelaporan'] = '';
                    $insert['tanda_tangan_spk'] = '';
                    $insert['tanda_tangan_spk_i'] = json_encode($data['tanda_tangan']);
                    break;
            }

            $tanda_tangan = TandaTanganLaporan::create($insert);
        } else {
            // Jika sudah ada, update field sesuai jenis tanda tangan
            $tanda_tangan = TandaTanganLaporan::where('lokasi', Session::get('lokasi'))->update([
                $data['field'] => json_encode($data['tanda_tangan'])
            ]);
        }
        return response()->json([
            'success' => true,
            'msg' => ucwords(str_replace('_', ' ', $data['field'])) . ' Berhasil diperbarui'
        ]);
    }

    public function invoice()
    {
        if (request()->ajax()) {
            $invoice = AdminInvoice::where('lokasi', Session::get('lokasi'))->with('jp')->withSum('trx', 'jumlah')->get();

            return DataTables::of($invoice)
                ->editColumn('tgl_invoice', function ($row) {
                    return Tanggal::tglIndo($row->tgl_invoice);
                })
                ->editColumn('jumlah', function ($row) {
                    return number_format($row->jumlah);
                })
                ->editColumn('status', function ($row) {
                    if ($row->status == 'PAID') {
                        return '<span class="badge badge-success">' . $row->status . '</span>';
                    }

                    return '<span class="badge badge-danger">' . $row->status . '</span>';
                })
                ->addColumn('saldo', function ($row) {
                    if ($row->trx_sum_jumlah) {
                        return number_format($row->jumlah - $row->trx_sum_jumlah);
                    }

                    return number_format($row->jumlah);
                })
                ->rawColumns(['status'])
                ->make(true);
        }

        $title = 'Daftar Invoice';
        return view('sop.invoice')->with(compact('title'));
    }

    public function calk(Request $request, Kecamatan $kec)
    {
        $data = $request->only([
            'peraturan_desa',
            'bantuan_rumah_tangga',
            'pengembangan_kapasitas',
            'pelatihan_masyarakat',
            'peningkatan_modal',
            'penambahan_investasi',
            'pendirian_unit_usaha',
        ]);

        $validate = Validator::make($data, [
            'peraturan_desa' => 'required',
            'bantuan_rumah_tangga' => 'required',
            'pengembangan_kapasitas' => 'required',
            'pelatihan_masyarakat' => 'required',
            'peningkatan_modal' => 'required',
            'penambahan_investasi' => 'required',
            'pendirian_unit_usaha' => 'required'
        ]);

        if ($validate->fails()) {
            return response()->json($validate->errors(), Response::HTTP_MOVED_PERMANENTLY);
        }

        $data = [
            'peraturan_desa' => $request->peraturan_desa,
            "D" => [
                "1" => [
                    "d" => [
                        "1" => $request->bantuan_rumah_tangga,
                        "2" => $request->pengembangan_kapasitas,
                        "3" => $request->pelatihan_masyarakat
                    ]
                ],
                "2" => [
                    "a" => str_replace(',', '', $request->peningkatan_modal),
                    "b" => str_replace(',', '', $request->penambahan_investasi),
                    "c" => str_replace(',', '', $request->pendirian_unit_usaha)
                ]
            ]
        ];

        $kec = Kecamatan::where('id', $kec->id)->update([
            'calk' => json_encode($data)
        ]);

        return response()->json([
            'success' => true,
            'msg' => 'Pengaturan CALK Berhasil Diperbarui.',
        ]);
    }

    public function kolek(Request $request, Kecamatan $kec)
    {
        $rules = [];
        $kolekData = [];

        // looping untuk 5 tingkat
        for ($i = 1; $i <= 5; $i++) {
            $rules["nama_kolek{$i}"] = 'nullable|string';
            $rules["pros_kolek{$i}"] = 'nullable|numeric';
            $rules["durasi{$i}"]     = 'nullable|numeric';
            $rules["satuan{$i}"]     = 'nullable|string';

            $kolekData[] = [
                'nama'       => $request->input("nama_kolek{$i}"),
                'prosentase' => $request->input("pros_kolek{$i}"),
                'durasi'     => $request->input("durasi{$i}"),
                'satuan'     => $request->input("satuan{$i}"),
            ];
        }

        // validasi
        $validate = Validator::make($request->all(), $rules);
        if ($validate->fails()) {
            return response()->json($validate->errors(), Response::HTTP_BAD_REQUEST);
        }


        $kecamatan = Kecamatan::where('id', $kec->id)->update([
            'kolek' => json_encode($kolekData)
        ]);

        return response()->json([
            'success' => true,
            'msg'     => 'Kolek Berhasil Diperbarui.',
        ]);
    }

    public function pesanWhatsapp(Request $request, Kecamatan $kec)
    {
        if ($kec->id != Session::get('lokasi')) {
            abort(404);
        }

        $data = $request->only([
            'tagihan',
            'angsuran',
        ]);

        $validate = Validator::make($data, [
            'tagihan' => 'required',
            'angsuran' => 'required',
        ]);

        if ($validate->fails()) {
            return response()->json($validate->errors(), Response::HTTP_MOVED_PERMANENTLY);
        }

        $wa = [
            'tagihan' => $data['tagihan'],
            'angsuran' => $data['angsuran'],
        ];

        Kecamatan::where('id', $kec->id)->update([
            'whatsapp' => $wa,
        ]);

        return response()->json([
            'success' => true,
            'msg' => 'Pengaturan Pesan Whatsapp Berhasil Diperbarui.',
        ]);
    }

    public function detailInvoice($inv)
    {
        $inv = AdminInvoice::where('idv', $inv)->with('jp')->first();

        $title = 'Invoice #' . $inv->nomor . ' - ' . $inv->jp->nama_jp;
        return view('sop.detail_invoice')->with(compact('title', 'inv'));
    }
}
