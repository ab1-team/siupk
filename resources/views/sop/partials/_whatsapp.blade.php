@php
    $pesan_wa = is_array($kec->whatsapp) ? $kec->whatsapp : (json_decode($kec->whatsapp, true) ?: []);
    $hasWaInstance = !empty($wa?->instance_name) || !empty($wa?->token);
@endphp

<form action="/pengaturan/pesan_whatsapp/{{ $kec->id }}" method="post" id="FormScanWhatsapp">
    @csrf
    @method('PUT')

    <div class="row">
        <div class="col-md-6 mb-3">
            <label for="tagihan" class="form-label">Pesan Tagihan</label>
            <textarea class="form-control" name="tagihan" id="tagihan" rows="12">{!! $pesan_wa['tagihan'] ?? '' !!}</textarea>
            <small class="text-muted d-block mt-1">
                Placeholder: {Nama Nasabah}, {Nama Kelompok}, {Nama Desa}, {Tagihan Pokok}, {Tagihan Jasa},
                {Angsuran Pokok}, {Angsuran Jasa}, {Tanggal Jatuh Tempo}, {Tanggal Bayar}, {Telpon},
                {Nama Lembaga}, {User Login}
            </small>
        </div>
        <div class="col-md-6 mb-3">
            <label for="angsuran" class="form-label">Pesan Angsuran</label>
            <textarea class="form-control" name="angsuran" id="angsuran" rows="12">{!! $pesan_wa['angsuran'] ?? '' !!}</textarea>
            <small class="text-muted d-block mt-1">
                Placeholder: {Nama Nasabah}, {Nama Kelompok}, {Nama Desa}, {Angsuran Pokok}, {Angsuran Jasa},
                {Tanggal Angsuran}, {Tanggal Bayar}, {Telpon}, {Nama Lembaga}, {User Login}
            </small>
        </div>
    </div>

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3">
        <div class="d-flex flex-wrap gap-2">
            <button type="button" id="BuatInstance" class="btn btn-sm btn-primary mb-0">
                <i class="material-icons text-sm me-1">add_link</i>
                Buat Instance
            </button>
            <button type="button" id="ScanWA" class="btn btn-sm btn-info mb-0">
                <i class="material-icons text-sm me-1">qr_code_scanner</i>
                <span class="btn-text">Scan WhatsApp</span>
            </button>
            <button type="button" id="HapusWa" class="btn btn-sm btn-danger mb-0" @disabled(!$hasWaInstance)>
                <i class="material-icons text-sm me-1">link_off</i>
                Hapus WhatsApp
            </button>
        </div>

        <button type="button" id="SimpanWhatsapp" data-target="#FormScanWhatsapp"
            class="btn btn-sm btn-github mb-0 btn-simpan">
            Simpan Perubahan
        </button>
    </div>
</form>
