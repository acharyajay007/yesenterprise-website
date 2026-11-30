<?php

namespace App\Http\Controllers;

use App\Services\CatalogueTransfer;
use Illuminate\Http\Request;

class CatalogueTransferController extends Controller
{
    public function export(Request $request, CatalogueTransfer $transfer)
    {
        abort_unless($request->user()?->is_admin, 403);

        return response()->streamDownload(function () use ($transfer) {
            echo json_encode($transfer->export(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        }, 'yesenterprise-catalogue.json', ['Content-Type' => 'application/json', 'Cache-Control' => 'no-store']);
    }
}
