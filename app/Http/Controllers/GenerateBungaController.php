<?php

namespace App\Http\Controllers;

use App\Services\SimpananBatchGenerator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class GenerateBungaController extends Controller
{
    public function index()
    {
        return view('generate_simpanan.index');
    }

    public function process(Request $request, SimpananBatchGenerator $batchGenerator)
    {
        @set_time_limit(300);

        $phase = (string) $request->input('phase', 'process');
        $lokasi = (int) $request->session()->get('lokasi');
        $runId = $request->input('run_id');

        try {
            if ($phase === 'start') {
                $result = $batchGenerator->start($lokasi, $request->input('cif'), $runId);
            } elseif ($phase === 'process') {
                $offset = (int) $request->input('offset', 0);

                if ($offset < 0) {
                    throw new \RuntimeException('Offset tidak valid.', 422);
                }

                $result = $batchGenerator->process($lokasi, $runId, $offset);
            } else {
                throw new \RuntimeException('Phase tidak valid.', 422);
            }

            return response()->json(['success' => true] + $result);
        } catch (\Throwable $e) {
            $status = (int) $e->getCode();

            if (!in_array($status, [409, 422], true)) {
                $status = 500;
            }

            if ($status === 500) {
                Log::error('Generate simpanan gagal', [
                    'phase' => $phase,
                    'lokasi' => $lokasi,
                    'run_id' => $runId,
                    'error' => $e->getMessage(),
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => $e->getMessage() ?: 'Terjadi kesalahan saat memproses generate simpanan.',
            ], $status);
        }
    }
}
