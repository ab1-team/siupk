@php
    $isPreview = ($type ?? null) === 'preview';
    $printOrientation = $print_orientation ?? null;

    if ($type == 'excel') {
        header('Content-type: application/vnd-ms-excel');
        header(
            'Content-Disposition: attachment; filename=' .
                ucwords(str_replace('_', ' ', $laporan)) .
                ' (' .
                ucwords($tgl) .
                ').xls',
        );
    }
@endphp

<!DOCTYPE html>
<html lang="en" translate="no">

<head>
    <meta charset="utf-8" />
    <meta name="description" content="Sistem Informasi Unit Pengelola Kegiatan Berbasis Web">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <meta name="keywords" content="upk, online, siupk, upk online, siupk online, asta brata teknologi, abt">
    <meta name="author" content="Enfii">

    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">

    <title>{{ ucwords(str_replace('_', ' ', $laporan)) }} ({{ ucwords($tgl) }})</title>
    <style>
        * {
            font-family: Arial, Helvetica, sans-serif;
        }

        html {
            margin: 75.59px;
            margin-left: 94.48px;
        }

        ul,
        ol {
            margin-left: -10px;
            page-break-inside: auto !important;
        }

        header {
            position: fixed;
            top: -10px;
            left: 0px;
            right: 0px;
        }

        table tr th,
        table tr td,
        table tr td table.p tr td {
            padding: 2px 4px !important;
        }

        table tr td table tr td {
            padding: 0 !important;
        }

        table.p0 tr th,
        table.p0 tr td {
            padding: 0px !important;
        }

        .break {
            page-break-after: always;
        }

        li {
            text-align: justify;
        }

        .l {
            border-left: 1px solid #000;
        }

        .t {
            border-top: 1px solid #000;
        }

        .r {
            border-right: 1px solid #000;
        }

        .b {
            border-bottom: 1px solid #000;
        }

        @if ($isPreview)
            html {
                margin: 0 !important;
            }

            body {
                margin: 0;
            }

            header {
                position: static;
                top: auto;
                left: auto;
                right: auto;
            }

            main {
                top: auto !important;
            }

            table.print-wrapper {
                width: 100%;
                border-collapse: collapse;
            }

            table.print-wrapper>thead>tr>td,
            table.print-wrapper>tbody>tr>td {
                padding: 0 !important;
            }

            @page {
                margin: 40px;

                @if ($printOrientation)
                    size: A4 {{ $printOrientation }};
                @else
                    size: A4;
                @endif
            }

            @media print {

                html,
                body,
                main {
                    margin: 0 !important;
                    padding: 0 !important;
                }
            }

        @endif
    </style>
</head>

<body>
    @if ($isPreview)
        <table class="print-wrapper">
            <thead>
                <tr>
                    <td>@include('pelaporan.layout.header')</td>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>
                        <main>
                            @yield('content')
                        </main>
                    </td>
                </tr>
            </tbody>
        </table>

        <script>
            window.addEventListener('load', function() {
                setTimeout(function() {
                    window.print();
                }, 250);
            });
        </script>
    @else
        @include('pelaporan.layout.header')

        @php
            $style = 'position: relative; top: 60px; font-size: 12px; padding-bottom: 37.79px;';
            if ($laporan == 'surat_pengantar') {
                $style = 'margin-top: 80px; font-size: 12px; padding-bottom: 37.79px;';
            }
        @endphp

        <main style="{{ $style }}">
            @yield('content')
        </main>
    @endif
</body>

</html>
