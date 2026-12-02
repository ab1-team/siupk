<!DOCTYPE html>
<html lang="id" translate="no">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Generate Simpanan</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary: #5DC4BF;
            --primary-dark: #47B3AE;
            --primary-light: #E0F4F3;
            --bg: #F5F8FA;
            --card: #ffffff;
            --text: #1F2937;
            --text-muted: #6B7280;
            --border: #E5E7EB;
            --success: #10B981;
            --warning: #F59E0B;
            --danger: #EF4444;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        [hidden] { display: none !important; }
        body {
            font-family: 'Inter', system-ui, -apple-system, sans-serif;
            background: var(--bg);
            color: var(--text);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }
        .step-header {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: white;
            padding: 18px 0;
            box-shadow: 0 2px 8px rgba(93, 196, 191, 0.15);
        }
        .step-container {
            display: flex;
            justify-content: center;
            max-width: 760px;
            margin: 0 auto;
            gap: 4px;
            padding: 0 16px;
        }
        .step {
            flex: 1;
            text-align: center;
            padding: 10px 8px;
            font-weight: 600;
            font-size: 13px;
            letter-spacing: 0.5px;
            background: rgba(255,255,255,0.15);
            color: rgba(255,255,255,0.7);
        }
        .step:first-child { border-radius: 8px 0 0 8px; }
        .step:last-child { border-radius: 0 8px 8px 0; }
        .step.active { background: rgba(255,255,255,0.95); color: var(--primary-dark); }
        .step-num {
            display: inline-block;
            width: 22px;
            height: 22px;
            line-height: 22px;
            border-radius: 50%;
            background: rgba(255,255,255,0.3);
            color: white;
            font-size: 12px;
            margin-right: 6px;
            vertical-align: middle;
        }
        .step.active .step-num { background: var(--primary); color: white; }
        .step.done { background: var(--success); color: white; }
        .step.done .step-num { background: rgba(255,255,255,0.3); color: white; }

        .content {
            flex: 1;
            display: flex;
            justify-content: center;
            align-items: flex-start;
            padding: 32px 16px;
        }
        .card {
            background: var(--card);
            border-radius: 14px;
            box-shadow: 0 4px 24px rgba(0,0,0,0.06);
            padding: 32px;
            width: 100%;
            max-width: 760px;
        }
        .card-header { display: flex; align-items: center; gap: 12px; margin-bottom: 6px; }
        .icon-box {
            width: 44px;
            height: 44px;
            border-radius: 10px;
            background: var(--primary-light);
            color: var(--primary-dark);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 22px;
            flex: 0 0 auto;
        }
        h2 { font-size: 20px; font-weight: 700; color: var(--text); }
        .subtitle { color: var(--text-muted); font-size: 14px; margin-bottom: 24px; }

        .form-group { margin-bottom: 18px; }
        label { display: block; font-size: 13px; font-weight: 600; color: var(--text); margin-bottom: 6px; }
        textarea {
            width: 100%;
            padding: 12px 14px;
            border: 1.5px solid var(--border);
            border-radius: 8px;
            font-size: 14px;
            font-family: inherit;
            color: var(--text);
            background: #fff;
            line-height: 1.5;
            resize: vertical;
            min-height: 110px;
            transition: all 0.2s;
        }
        textarea:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px var(--primary-light);
        }
        textarea:disabled { background: #F3F4F6; color: var(--text-muted); }
        .hint { font-size: 12px; color: var(--text-muted); margin-top: 6px; line-height: 1.5; }
        .hint code {
            background: var(--primary-light);
            color: var(--primary-dark);
            padding: 1px 6px;
            border-radius: 4px;
            font-size: 11px;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            background: var(--primary);
            color: white;
            padding: 12px 20px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-size: 14px;
            font-weight: 600;
            font-family: inherit;
            transition: all 0.2s;
            text-decoration: none;
        }
        .btn:hover:not(:disabled) { background: var(--primary-dark); transform: translateY(-1px); }
        .btn:active:not(:disabled) { transform: translateY(0); }
        .btn:disabled { background: #CBD5E1; cursor: not-allowed; }
        .btn-block { width: 100%; }
        .btn-outline { background: transparent; color: var(--text); border: 1.5px solid var(--border); }
        .btn-outline:hover:not(:disabled) { background: var(--bg); color: var(--text); }

        .alert { padding: 12px 14px; border-radius: 8px; margin-bottom: 16px; font-size: 13px; }
        .alert-error { background: #FEE2E2; color: #991B1B; border-left: 3px solid var(--danger); }
        .alert-warning { background: #FEF3C7; color: #92400E; border-left: 3px solid var(--warning); }

        .mt-16 { margin-top: 16px; }
        .mt-24 { margin-top: 24px; }

        .stat-row {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 12px;
            margin-bottom: 14px;
        }
        .stat-box {
            background: var(--bg);
            border-radius: 10px;
            padding: 12px 14px;
        }
        .stat-label { font-size: 12px; color: var(--text-muted); margin-bottom: 4px; }
        .stat-value { font-size: 18px; font-weight: 700; color: var(--text); }

        .progress {
            height: 12px;
            width: 100%;
            background: #E5E7EB;
            border-radius: 999px;
            overflow: hidden;
        }
        .progress-bar {
            height: 100%;
            width: 0;
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            border-radius: 999px;
            transition: width 0.3s ease;
        }
        .progress-text {
            display: flex;
            justify-content: space-between;
            font-size: 12px;
            color: var(--text-muted);
            margin-top: 6px;
        }

        .log {
            margin-top: 16px;
            background: #0F172A;
            color: #E2E8F0;
            border-radius: 10px;
            padding: 12px 14px;
            max-height: 220px;
            overflow-y: auto;
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 12px;
            line-height: 1.6;
        }
        .log-empty { color: #94A3B8; }
        .log-item { white-space: pre-wrap; word-break: break-word; }
        .log-warn { color: #FCD34D; }
        .log-error { color: #FCA5A5; }
        .log-success { color: #6EE7B7; }

        .summary-card {
            background: #ECFDF5;
            border: 1px solid #A7F3D0;
            border-left: 4px solid var(--success);
            border-radius: 10px;
            padding: 16px 18px;
            margin-bottom: 18px;
        }
        .summary-card h3 { font-size: 16px; color: #065F46; margin-bottom: 10px; }
        .summary-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 8px 16px;
            font-size: 13px;
            color: #047857;
        }
        .summary-grid strong { color: #065F46; }

        .problem-list { display: flex; flex-direction: column; gap: 8px; }
        .problem-title {
            font-size: 13px;
            font-weight: 700;
            color: var(--text);
            margin: 14px 0 4px;
        }
        .problem-item {
            background: #FFF7ED;
            border-left: 3px solid var(--warning);
            border-radius: 8px;
            padding: 10px 12px;
            font-size: 12px;
            color: #7C2D12;
            word-break: break-word;
        }
        .problem-item strong { color: #9A3412; }
        .muted { color: var(--text-muted); font-size: 13px; }

        @media (max-width: 560px) {
            .card { padding: 22px; }
            .step { font-size: 11px; padding: 8px 4px; }
            .step-num { display: none; }
            .stat-row { grid-template-columns: 1fr; }
            .summary-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    <header class="step-header">
        <div class="step-container">
            <div class="step active" id="step1"><span class="step-num">1</span>INPUT CIF</div>
            <div class="step" id="step2"><span class="step-num">2</span>PROSES</div>
            <div class="step" id="step3"><span class="step-num">3</span>SELESAI</div>
        </div>
    </header>

    <div class="content">
        <div class="card">
            <div class="card-header">
                <div class="icon-box">⚙</div>
                <div>
                    <h2>Generate Simpanan</h2>
                    <p class="subtitle" style="margin-bottom: 0">
                        {{ Session::get('nama_lembaga') ?: 'Sinkronkan real simpanan dengan transaksi' }}
                    </p>
                </div>
            </div>

            <p class="subtitle mt-16">
                Masukkan CIF yang ingin di-generate. Proses berjalan per batch agar tidak terkena timeout.
            </p>

            <div class="alert alert-error" id="fatalAlert" hidden></div>

            <form id="generateForm">
                <div class="form-group">
                    <label for="cif">Daftar CIF</label>
                    <textarea id="cif" name="cif" placeholder="Contoh: 1, 2, 3, 6, 8, 145"></textarea>
                    <div class="hint">
                        Kosongkan untuk memproses <strong>semua CIF</strong> pada lokasi ini.
                        Bisa dipisah koma, spasi, baris baru, atau titik koma.
                        Duplikat otomatis dihapus.
                    </div>
                </div>
                <button type="submit" class="btn btn-block" id="startBtn">Generate</button>
            </form>

            <section id="progressSection" class="mt-24" hidden>
                <div class="stat-row">
                    <div class="stat-box">
                        <div class="stat-label">Diproses</div>
                        <div class="stat-value" id="processedText">0 / 0</div>
                    </div>
                    <div class="stat-box">
                        <div class="stat-label">Berhasil</div>
                        <div class="stat-value" id="successText">0</div>
                    </div>
                    <div class="stat-box">
                        <div class="stat-label">Gagal</div>
                        <div class="stat-value" id="failedText">0</div>
                    </div>
                </div>

                <div class="progress">
                    <div class="progress-bar" id="progressBar"></div>
                </div>
                <div class="progress-text">
                    <span id="progressLabel">0 / 0 CIF</span>
                    <span id="percentText">0%</span>
                </div>

                <div class="log" id="log">
                    <div class="log-empty">Log proses akan muncul di sini...</div>
                </div>
            </section>

            <section id="retrySection" class="mt-24" hidden>
                <div class="alert alert-error" id="retryMessage"></div>
                <button type="button" class="btn" id="retryBtn">Coba Lagi Batch Ini</button>
            </section>

            <section id="summarySection" class="mt-24" hidden>
                <div class="summary-card">
                    <h3>✓ Proses Generate Selesai</h3>
                    <div class="summary-grid">
                        <div>Total target: <strong id="summaryTotal">0</strong> CIF</div>
                        <div>Diproses: <strong id="summaryProcessed">0</strong> CIF</div>
                        <div>Berhasil: <strong id="summarySuccess">0</strong> CIF</div>
                        <div>Gagal: <strong id="summaryFailed">0</strong> CIF</div>
                    </div>
                </div>

                <div class="problem-list" id="problemList"></div>

                <button type="button" class="btn btn-outline mt-24" id="againBtn">Generate Lagi</button>
            </section>
        </div>
    </div>

    <script>
        (function () {
            'use strict';

            const processUrl = @json(route('generate.simpanan.process'));
            const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
            const batchSize = {{ \App\Services\SimpananBatchGenerator::BATCH_SIZE }};
            const requestTimeout = 300000;

            let runId = null;
            let cifInput = '';
            let total = 0;
            let processed = 0;
            let successCount = 0;
            let failedCount = 0;
            let nextOffset = 0;
            let pendingOffset = null;
            let running = false;
            let invalidCifs = [];
            let notFoundCifs = [];
            let failures = new Map();

            const el = {
                form: document.getElementById('generateForm'),
                cif: document.getElementById('cif'),
                startBtn: document.getElementById('startBtn'),
                fatalAlert: document.getElementById('fatalAlert'),
                progressSection: document.getElementById('progressSection'),
                processedText: document.getElementById('processedText'),
                successText: document.getElementById('successText'),
                failedText: document.getElementById('failedText'),
                progressBar: document.getElementById('progressBar'),
                progressLabel: document.getElementById('progressLabel'),
                percentText: document.getElementById('percentText'),
                log: document.getElementById('log'),
                retrySection: document.getElementById('retrySection'),
                retryMessage: document.getElementById('retryMessage'),
                retryBtn: document.getElementById('retryBtn'),
                summarySection: document.getElementById('summarySection'),
                summaryTotal: document.getElementById('summaryTotal'),
                summaryProcessed: document.getElementById('summaryProcessed'),
                summarySuccess: document.getElementById('summarySuccess'),
                summaryFailed: document.getElementById('summaryFailed'),
                problemList: document.getElementById('problemList'),
                againBtn: document.getElementById('againBtn'),
            };

            function makeRunId() {
                if (window.crypto && typeof window.crypto.randomUUID === 'function') {
                    return window.crypto.randomUUID();
                }

                return 'run-' + Date.now() + '-' + Math.random().toString(36).slice(2, 12);
            }

            function setStep(active) {
                ['step1', 'step2', 'step3'].forEach(function (id, index) {
                    const step = document.getElementById(id);
                    step.classList.remove('active', 'done');

                    if (index + 1 < active) {
                        step.classList.add('done');
                    } else if (index + 1 === active) {
                        step.classList.add('active');
                    }
                });
            }

            function setBusy(busy) {
                el.startBtn.disabled = busy;
                el.cif.disabled = busy;
                el.startBtn.textContent = busy ? 'Memproses...' : 'Generate';
            }

            function showFatal(message) {
                el.fatalAlert.textContent = message;
                el.fatalAlert.hidden = false;
            }

            function clearFatal() {
                el.fatalAlert.textContent = '';
                el.fatalAlert.hidden = true;
            }

            function updateProgress(done, target) {
                done = Number(done) || 0;
                target = Number(target) || 0;

                const pct = target > 0
                    ? Math.min(100, Math.floor((done / target) * 100))
                    : (done > 0 ? 100 : 0);

                el.processedText.textContent = done + ' / ' + target;
                el.progressLabel.textContent = done + ' / ' + target + ' CIF';
                el.percentText.textContent = pct + '%';
                el.progressBar.style.width = pct + '%';
                el.successText.textContent = String(successCount);
                el.failedText.textContent = String(failedCount);
            }

            function log(message, type) {
                const empty = el.log.querySelector('.log-empty');
                if (empty) {
                    empty.remove();
                }

                const item = document.createElement('div');
                item.className = 'log-item' + (type ? ' log-' + type : '');

                const now = new Date();
                const time = now.toLocaleTimeString('id-ID', { hour12: false });
                item.textContent = '[' + time + '] ' + message;

                el.log.appendChild(item);
                el.log.scrollTop = el.log.scrollHeight;
            }

            function resetUi() {
                runId = null;
                total = 0;
                processed = 0;
                successCount = 0;
                failedCount = 0;
                nextOffset = 0;
                pendingOffset = null;
                running = false;
                invalidCifs = [];
                notFoundCifs = [];
                failures = new Map();

                clearFatal();
                el.progressSection.hidden = true;
                el.retrySection.hidden = true;
                el.summarySection.hidden = true;
                el.problemList.innerHTML = '';
                el.log.innerHTML = '<div class="log-empty">Log proses akan muncul di sini...</div>';
                updateProgress(0, 0);
                setStep(1);
            }

            function showRetry(offset, message) {
                running = false;
                setBusy(false);
                pendingOffset = offset;

                el.retrySection.hidden = false;
                el.retryMessage.textContent = offset === null
                    ? 'Gagal memulai proses: ' + message
                    : 'Batch offset ' + offset + ' gagal: ' + message;
            }

            function hideRetry() {
                el.retrySection.hidden = true;
                el.retryMessage.textContent = '';
                pendingOffset = null;
            }

            async function post(data, timeoutMs) {
                const controller = new AbortController();
                const timer = setTimeout(function () {
                    controller.abort();
                }, timeoutMs || requestTimeout);

                try {
                    const response = await fetch(processUrl, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                        },
                        body: new URLSearchParams(data).toString(),
                        signal: controller.signal,
                    });

                    let payload = null;
                    try {
                        payload = await response.json();
                    } catch (error) {
                        payload = null;
                    }

                    if (!response.ok) {
                        const message = payload && payload.message
                            ? payload.message
                            : 'HTTP ' + response.status;

                        const err = new Error(message);
                        err.status = response.status;
                        throw err;
                    }

                    if (!payload) {
                        throw new Error('Response server tidak valid.');
                    }

                    return payload;
                } catch (error) {
                    if (error.name === 'AbortError') {
                        error.message = 'Request melebihi batas waktu ' + Math.round((timeoutMs || requestTimeout) / 1000) + ' detik.';
                    }

                    throw error;
                } finally {
                    clearTimeout(timer);
                }
            }

            function applyStartResponse(response) {
                if (response.run_id) {
                    runId = response.run_id;
                }

                total = Number(response.total) || 0;
                processed = Number(response.processed) || 0;
                nextOffset = Number(response.next_offset) || 0;
                successCount = Number(response.success_count) || 0;
                failedCount = Number(response.failed_count) || 0;
                failures = new Map();
                invalidCifs = Array.isArray(response.invalid) ? response.invalid : [];
                notFoundCifs = Array.isArray(response.not_found) ? response.not_found : [];

                if (Array.isArray(response.all_errors)) {
                    response.all_errors.forEach(function (item) {
                        failures.set(String(item.cif), item.message);
                    });
                }

                el.progressSection.hidden = false;
                updateProgress(processed, total);

                if (invalidCifs.length > 0) {
                    log('CIF tidak valid: ' + invalidCifs.join(', '), 'warn');
                }

                if (notFoundCifs.length > 0) {
                    log('CIF tidak ditemukan: ' + notFoundCifs.join(', '), 'warn');
                }

                if (response.done) {
                    finish(response);
                    return true;
                }

                if (processed > 0) {
                    log('Melanjutkan proses dari ' + processed + ' CIF yang sudah diproses.', 'warn');
                }

                log('Total target: ' + total + ' CIF. Batch size: ' + (response.batch_size || batchSize) + '.');

                return false;
            }

            function finish(response) {
                running = false;
                setBusy(false);
                hideRetry();

                if (Array.isArray(response.all_errors)) {
                    failures = new Map();
                    response.all_errors.forEach(function (item) {
                        failures.set(String(item.cif), item.message);
                    });
                }

                total = Number(response.total) || total;
                processed = Number(response.processed);
                if (isNaN(processed)) {
                    processed = Math.min(total, Math.max(0, total - failures.size));
                }

                successCount = Number(response.success_count);
                if (isNaN(successCount)) {
                    successCount = Math.max(0, processed - failures.size);
                }

                failedCount = Number(response.failed_count);
                if (isNaN(failedCount)) {
                    failedCount = failures.size;
                }

                updateProgress(processed, total);
                renderSummary();
                log('Proses selesai.', 'success');
                setStep(3);
                runId = null;
            }

            function appendProblem(title) {
                const heading = document.createElement('div');
                heading.className = 'problem-title';
                heading.textContent = title;
                el.problemList.appendChild(heading);
            }

            function appendProblemItem(cif, message) {
                const item = document.createElement('div');
                item.className = 'problem-item';

                const strong = document.createElement('strong');
                strong.textContent = 'CIF ' + cif;

                item.appendChild(strong);

                if (message) {
                    item.appendChild(document.createTextNode(': ' + message));
                }

                el.problemList.appendChild(item);
            }

            function renderSummary() {
                el.summarySection.hidden = false;
                el.summaryTotal.textContent = String(total);
                el.summaryProcessed.textContent = String(processed);
                el.summarySuccess.textContent = String(successCount);
                el.summaryFailed.textContent = String(failedCount);
                el.problemList.innerHTML = '';

                const sortedFailures = Array.from(failures.entries()).sort(function (a, b) {
                    return Number(a[0]) - Number(b[0]);
                });

                if (sortedFailures.length > 0) {
                    appendProblem('CIF gagal diproses');
                    sortedFailures.forEach(function (entry) {
                        appendProblemItem(entry[0], entry[1]);
                    });
                }

                if (notFoundCifs.length > 0) {
                    appendProblem('CIF tidak ditemukan');
                    notFoundCifs.forEach(function (cif) {
                        appendProblemItem(cif, 'CIF tidak ada pada data simpanan lokasi ini.');
                    });
                }

                if (invalidCifs.length > 0) {
                    appendProblem('Input tidak valid (diabaikan)');
                    invalidCifs.forEach(function (token) {
                        appendProblemItem(token, 'Bukan angka CIF yang valid.');
                    });
                }

                if (sortedFailures.length === 0 && notFoundCifs.length === 0 && invalidCifs.length === 0) {
                    const empty = document.createElement('p');
                    empty.className = 'muted';
                    empty.textContent = 'Tidak ada CIF bermasalah.';
                    el.problemList.appendChild(empty);
                }
            }

            async function runBatches() {
                while (running) {
                    const offset = nextOffset;
                    pendingOffset = offset;

                    try {
                        const response = await post({
                            phase: 'process',
                            run_id: runId,
                            offset: offset,
                        });

                        hideRetry();

                        if (response.total !== undefined && response.total !== null) {
                            total = Number(response.total) || 0;
                        }

                        if (response.processed !== undefined && response.processed !== null) {
                            processed = Number(response.processed) || 0;
                        }

                        nextOffset = Number(response.next_offset);
                        if (isNaN(nextOffset)) {
                            nextOffset = offset + (Number(response.batch_count) || 0);
                        }

                        if (response.success_count !== undefined && response.success_count !== null) {
                            successCount = Number(response.success_count) || 0;
                        }

                        if (response.failed_count !== undefined && response.failed_count !== null) {
                            failedCount = Number(response.failed_count) || 0;
                        }

                        if (Array.isArray(response.errors)) {
                            response.errors.forEach(function (item) {
                                failures.set(String(item.cif), item.message);
                            });
                        }

                        if (Array.isArray(response.all_errors)) {
                            failures = new Map();
                            response.all_errors.forEach(function (item) {
                                failures.set(String(item.cif), item.message);
                            });
                        }

                        updateProgress(processed, total);

                        const batchCount = Number(response.batch_count) || 0;
                        const batchFailed = Number(response.batch_error_count);
                        const batchSuccess = Number(response.batch_success_count);

                        log(
                            'Batch offset ' + offset + ': ' + batchCount + ' CIF, ' +
                            (isNaN(batchSuccess) ? (batchCount - (isNaN(batchFailed) ? 0 : batchFailed)) : batchSuccess) +
                            ' berhasil, ' + (isNaN(batchFailed) ? 0 : batchFailed) + ' gagal.',
                            (batchFailed > 0 ? 'warn' : '')
                        );

                        if (response.done) {
                            finish(response);
                            return;
                        }

                        if (nextOffset <= offset) {
                            throw new Error('Server tidak memajukan offset batch. Silakan mulai ulang proses.');
                        }
                    } catch (error) {
                        log('Batch offset ' + offset + ' gagal: ' + error.message, 'error');
                        showRetry(offset, error.message);
                        return;
                    }
                }
            }

            async function startGenerate() {
                if (running) {
                    return;
                }

                cifInput = el.cif.value;

                if (!cifInput.trim()) {
                    const ok = window.confirm('Input CIF kosong. Semua CIF pada lokasi ini akan di-generate. Lanjutkan?');
                    if (!ok) {
                        return;
                    }
                }

                const previousRunId = runId;
                resetUi();

                // Pakai ulang run yang gagal agar start bisa resume, bukan membuat
                // run baru yang akan ditolak sebagai proses ganda.
                runId = previousRunId || makeRunId();
                running = true;
                clearFatal();
                setBusy(true);
                el.progressSection.hidden = false;
                setStep(2);
                log('Memulai proses generate...');

                try {
                    const response = await post({
                        phase: 'start',
                        cif: cifInput,
                        run_id: runId,
                    });

                    if (!applyStartResponse(response)) {
                        await runBatches();
                    }
                } catch (error) {
                    log('Gagal memulai: ' + error.message, 'error');

                    if (error.status === 409 || error.status === 422) {
                        running = false;
                        setBusy(false);
                        showFatal(error.message);
                        return;
                    }

                    showRetry(null, error.message);
                }
            }

            async function retry() {
                if (running) {
                    return;
                }

                const retryOffset = pendingOffset;
                hideRetry();
                running = true;
                setBusy(true);
                clearFatal();

                if (retryOffset === null) {
                    log('Mencoba ulang memulai proses...');

                    try {
                        const response = await post({
                            phase: 'start',
                            cif: cifInput,
                            run_id: runId,
                        });

                        if (!applyStartResponse(response)) {
                            await runBatches();
                        }
                    } catch (error) {
                        log('Gagal memulai ulang: ' + error.message, 'error');

                        if (error.status === 409 || error.status === 422) {
                            running = false;
                            setBusy(false);
                            showFatal(error.message);
                            return;
                        }

                        showRetry(null, error.message);
                    }

                    return;
                }

                nextOffset = retryOffset;
                log('Mencoba ulang batch offset ' + retryOffset + '...');
                await runBatches();
            }

            el.form.addEventListener('submit', function (event) {
                event.preventDefault();
                startGenerate();
            });

            el.retryBtn.addEventListener('click', retry);

            el.againBtn.addEventListener('click', function () {
                resetUi();
                cifInput = '';
                el.cif.value = '';
                el.cif.focus();
            });
        })();
    </script>
</body>
</html>
