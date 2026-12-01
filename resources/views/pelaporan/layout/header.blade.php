@php
    $headerLogo =
        ($isPreview ?? false)
            ? '/storage/logo/' . $logo
            : '../storage/app/public/logo/' . $logo;
@endphp

<header>
    @if ($laporan == 'surat_pengantar')
        <table width="100%" style="border-bottom: 1px double #000; border-width: 4px;">
            <tr>
                <td width="70">
                    <img src="{{ $headerLogo }}" height="70"
                        alt="{{ $kec->id }}">
                </td>
                <td align="center">
                    <div>{{ strtoupper($nama_lembaga) }}</div>
                    <div>
                        <b>{{ strtoupper($nama_kecamatan) }}</b>
                    </div>
                    <div style="font-size: 10px; color: grey;">
                        <i>{{ $nomor_usaha }}</i>
                    </div>
                    <div style="font-size: 10px; color: grey;">
                        <i>{{ $info }}</i>
                    </div>
                    <div style="font-size: 10px; color: grey;">
                        <i>{{ $email }}</i>
                    </div>
                </td>
            </tr>
        </table>
    @else
        <table width="100%" style="border-bottom: 1px solid grey;">
            <tr>
                <td width="30">
                    <img src="{{ $headerLogo }}" width="40"
                        alt="{{ $logo }}">
                </td>
                <td>
                    <div style="font-size: 12px;">{{ strtoupper($nama_lembaga) }}</div>
                    <div style="font-size: 12px;">
                        <b>{{ strtoupper($nama_kecamatan) }}</b>
                    </div>
                    <div style="font-size: 8px;">
                        {{ $nomor_usaha }}
                    </div>
                    <div style="font-size: 8px;">
                        <i>{{ $info }}</i>
                    </div>
                </td>
            </tr>
        </table>
    @endif
</header>
