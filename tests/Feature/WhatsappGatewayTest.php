<?php

namespace Tests\Feature;

use App\Models\Kecamatan;
use App\Models\User;
use App\Models\Whatsapp;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Integrasi WA Gateway berbasis n8n sesuai WA-GATEWAY-API.md.
 */
class WhatsappGatewayTest extends TestCase
{
    use DatabaseTransactions;

    private Kecamatan $kec;

    protected function setUp(): void
    {
        parent::setUp();

        $this->kec = Kecamatan::orderBy('id')->first();

        if (! $this->kec) {
            $this->markTestSkipped('Tidak ada data kecamatan untuk diuji.');
        }

        config([
            'wagateway.base'    => 'https://gateway.test/webhook',
            'wagateway.url'     => 'https://gateway.test/webhook',
            'wagateway.key'             => 'user:pass',
            'wagateway.timeout'         => 5,
            'wagateway.retry_delay_ms'  => 0,
        ]);

        $user = new User;
        $user->uname = 'uji-wa-gateway';
        $user->namadepan = 'Uji';
        $user->namabelakang = 'Gateway';
        $user->lokasi = $this->kec->id;
        $user->level = 1;
        $user->hak_akses = '';
        $user->akses_menu = '';
        $user->akses_tombol = '';

        $this->actingAs($user, 'web');

        $this->withSession([
            'lokasi' => $this->kec->id,
            'menu' => collect(),
            'tombol' => [],
            'logo' => null,
            'nama' => 'Uji Gateway',
            'nama_lembaga' => 'UPK Uji',
            'foto' => null,
            'angsuran' => false,
            'unpaidInvoice' => 0,
        ]);
    }

    private function buatSession(array $attributes = []): Whatsapp
    {
        return Whatsapp::updateOrCreate(
            ['lokasi' => $this->kec->id],
            array_merge([
                'nama' => 'UPK Uji',
                'instance_name' => 'app-upk-uji-'.$this->kec->id,
                'token' => 'app-upk-uji-'.$this->kec->id,
                'status' => 'pending',
            ], $attributes)
        );
    }

    public function test_instance_state_mengembalikan_not_registered_tanpa_instance(): void
    {
        Whatsapp::where('lokasi', $this->kec->id)->delete();

        Http::fake();

        $this->getJson('/pengaturan/whatsapp/instance_state')
            ->assertOk()
            ->assertJson([
                'success' => true,
                'state'   => 'not_registered',
                'qr'      => null,
            ]);

        Http::assertNothingSent();
    }

    public function test_instance_state_memakai_basic_auth_dan_user_agent_chrome(): void
    {
        $instance = 'app-upk-uji-'.$this->kec->id;
        $this->buatSession();

        Http::fake([
            'gateway.test/webhook/instance-state*' => Http::response([
                'success' => true,
                'instance' => [
                    'name' => $instance,
                    'status' => 'open',
                ],
            ]),
        ]);

        $this->getJson('/pengaturan/whatsapp/instance_state?instance='.$instance)
            ->assertOk()
            ->assertJson([
                'success' => true,
                'state'   => 'connected',
            ]);

        Http::assertSent(function ($request) {
            return $request->hasHeader('Authorization', 'Basic '.base64_encode('user:pass'))
                && str_contains($request->header('User-Agent')[0] ?? '', 'Chrome/124');
        });

        $this->assertSame('connected', Whatsapp::where('lokasi', $this->kec->id)->first()->status);
    }

    public function test_instance_state_body_kosong_memakai_status_lokal(): void
    {
        $this->buatSession(['status' => 'pending']);

        Http::fake([
            'gateway.test/webhook/instance-state*' => Http::response('', 200),
        ]);

        $this->getJson('/pengaturan/whatsapp/instance_state')
            ->assertOk()
            ->assertJson([
                'success' => true,
                'state'   => 'pending',
            ]);
    }

    public function test_save_device_membuat_instance_dan_menyimpan_qr(): void
    {
        Whatsapp::where('lokasi', $this->kec->id)->delete();

        Http::fake([
            'gateway.test/webhook/create-instance' => Http::response([
                'success' => true,
                'instance' => [
                    'name' => 'app-'.$this->kec->id,
                    'status' => 'connecting',
                    'qr' => 'data:image/png;base64,AAA',
                ],
            ]),
        ]);

        $this->postJson('/pengaturan/whatsapp/save_device')
            ->assertOk()
            ->assertJson([
                'success' => true,
                'qr'      => 'data:image/png;base64,AAA',
                'state'   => 'pending',
            ]);

        $wa = Whatsapp::where('lokasi', $this->kec->id)->first();

        $this->assertNotNull($wa);
        $this->assertStringStartsWith('app-', $wa->instance_name);
        $this->assertSame($wa->instance_name, $wa->token);
        $this->assertSame('pending', $wa->status);
    }

    public function test_create_instance_retry_saat_502_lalu_berhasil(): void
    {
        Whatsapp::where('lokasi', $this->kec->id)->delete();

        Http::fake([
            'gateway.test/webhook/create-instance' => Http::sequence()
                ->push(['message' => 'Bad gateway'], 502)
                ->push([
                    'success' => true,
                    'data' => [
                        'instance' => [
                            'name' => 'app-retry-'.$this->kec->id,
                            'status' => 'connecting',
                            'qr' => 'data:image/png;base64,RETRY',
                        ],
                    ],
                ]),
        ]);

        $this->postJson('/pengaturan/whatsapp/save_device')
            ->assertOk()
            ->assertJson([
                'success' => true,
                'qr'      => 'data:image/png;base64,RETRY',
            ]);

        // Satu request pertama 502, satu retry berhasil.
        Http::assertSentCount(2);
    }

    public function test_save_device_fallback_ke_instance_state_saat_create_502(): void
    {
        Whatsapp::where('lokasi', $this->kec->id)->delete();

        Http::fake([
            'gateway.test/webhook/create-instance' => Http::response(
                ['message' => 'Bad gateway'],
                502
            ),
            'gateway.test/webhook/instance-state*' => Http::response([
                'success' => true,
                'data' => [
                    'instance' => [
                        'name' => 'app-fallback-'.$this->kec->id,
                        'status' => 'connecting',
                        'qr' => 'data:image/png;base64,FALLBACK',
                    ],
                ],
            ]),
        ]);

        $this->postJson('/pengaturan/whatsapp/save_device')
            ->assertOk()
            ->assertJson([
                'success' => true,
                'qr'      => 'data:image/png;base64,FALLBACK',
                'state'   => 'pending',
            ]);

        $this->assertSame('pending', Whatsapp::where('lokasi', $this->kec->id)->first()->status);
    }

    public function test_save_device_tetap_gagal_jika_create_dan_state_gagal(): void
    {
        Whatsapp::where('lokasi', $this->kec->id)->delete();

        Http::fake([
            'gateway.test/webhook/create-instance' => Http::response(
                ['message' => 'Bad gateway'],
                502
            ),
            'gateway.test/webhook/instance-state*' => Http::response('', 200),
        ]);

        $this->postJson('/pengaturan/whatsapp/save_device')
            ->assertStatus(502)
            ->assertJson(['success' => false]);

        $this->assertNull(Whatsapp::where('lokasi', $this->kec->id)->first());
    }

    public function test_delete_session_menghapus_instance_dan_row_lokal(): void
    {
        $instance = 'app-upk-uji-'.$this->kec->id;
        $this->buatSession(['instance_name' => $instance, 'token' => $instance]);

        Http::fake([
            'gateway.test/webhook/delete-instance*' => Http::response(['success' => true]),
        ]);

        $this->postJson('/pengaturan/whatsapp/delete_session')
            ->assertOk()
            ->assertJson([
                'success' => true,
                'deleted' => 1,
            ]);

        $this->assertNull(Whatsapp::where('lokasi', $this->kec->id)->first());

        Http::assertSent(function ($request) use ($instance) {
            return $request->method() === 'DELETE'
                && str_contains($request->url(), 'instance='.$instance);
        });
    }

    public function test_send_message_mengirim_payload_dan_delay(): void
    {
        $this->buatSession();

        Http::fake([
            'gateway.test/webhook/send-message' => Http::response(['success' => true]),
        ]);

        $this->postJson('/wa/send', [
            'number' => '628123456789',
            'text' => 'Halo',
        ])
            ->assertOk()
            ->assertJson(['success' => true])
            ->assertJsonStructure(['success', 'delay']);

        Http::assertSent(function ($request) {
            $data = $request->data();

            return str_contains($request->url(), '/send-message')
                && $data['number'] === '628123456789'
                && $data['text'] === 'Halo'
                && $data['delay'] >= 1500
                && $data['delay'] <= 3500;
        });
    }

    public function test_send_bulk_mengirim_semua_pesan(): void
    {
        $this->buatSession();

        Http::fake([
            'gateway.test/webhook/send-messages' => Http::response(['success' => true]),
        ]);

        $this->postJson('/wa/send-bulk', [
            'messages' => [
                ['number' => '628111', 'text' => 'Satu'],
                ['number' => '628222', 'text' => 'Dua'],
            ],
        ])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'count' => 2,
            ]);

        Http::assertSent(function ($request) {
            $data = $request->data();

            return str_contains($request->url(), '/send-messages')
                && count($data['messages']) === 2
                && $data['messages'][0] === ['number' => '628111', 'text' => 'Satu'];
        });
    }

    public function test_send_message_tanpa_instance_ditolak(): void
    {
        Whatsapp::where('lokasi', $this->kec->id)->delete();

        Http::fake();

        $this->postJson('/wa/send', [
            'number' => '628123',
            'text' => 'Halo',
        ])->assertStatus(422);

        Http::assertNothingSent();
    }

    public function test_history_meneruskan_body_n8n(): void
    {
        $this->buatSession();

        Http::fake([
            'gateway.test/webhook/history-message*' => Http::response([
                'success' => true,
                'data' => [
                    ['whatsapp_id' => '1', 'message' => 'test', 'status' => 'sent'],
                ],
            ]),
        ]);

        $this->getJson('/wa/history')
            ->assertOk()
            ->assertJson([
                'success' => true,
                'data' => [
                    ['whatsapp_id' => '1', 'message' => 'test', 'status' => 'sent'],
                ],
            ]);
    }
}
