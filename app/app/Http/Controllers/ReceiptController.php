<?php

namespace App\Http\Controllers;

use App\Models\PublicService;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\Response;

class ReceiptController extends Controller
{
    /**
     * Build SVG QR code directly with bacon/bacon-qr-code (replaces abandoned simple-qrcode).
     */
    protected function buildSvgQr(string $content, int $size = 200): string
    {
        $renderer = new ImageRenderer(
            new RendererStyle($size),
            new SvgImageBackEnd
        );

        return (new Writer($renderer))->writeString($content, 'UTF-8', ErrorCorrectionLevel::H());
    }

    /**
     * Block public receipt access for sensitive/confidential complaints.
     */
    protected function authorizeReceiptAccess(PublicService $service): void
    {
        if ($service->is_sensitive || $service->privacy_type === PublicService::PRIVACY_RAHASIA) {
            abort_unless(auth()->user()?->isCoreSuperAdmin(), 403, 'Struk aduan rahasia hanya dapat diakses oleh pimpinan.');
        }
    }

    /**
     * Attach strict anti-cache/anti-index/anti-referrer headers to receipts.
     *
     * @param  Response  $response
     * @return Response
     */
    protected function applyPrivacyHeaders($response)
    {
        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, private');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    /**
     * Generate PDF Receipt with QR Code
     */
    public function generateReceipt($uuid)
    {
        $service = PublicService::where('uuid', $uuid)
            ->with(['desa', 'handler'])
            ->firstOrFail();

        $this->authorizeReceiptAccess($service);

        // Generate QR Code as SVG instead of PNG (removes imagick dependency)
        $trackingUrl = route('public.tracking').'?q='.$service->uuid;
        $qrCode = base64_encode($this->buildSvgQr($trackingUrl, 200));

        // Prepare data for PDF
        $data = [
            'service' => $service,
            'qrCode' => $qrCode,
            'trackingUrl' => $trackingUrl,
            'appProfile' => appProfile(),
        ];

        // Generate PDF
        $pdf = Pdf::loadView('receipts.service-receipt', $data)
            ->setPaper('a4', 'portrait');

        // Download filename
        $filename = 'Struk_Pengajuan_'.$service->uuid.'.pdf';

        return $this->applyPrivacyHeaders($pdf->download($filename));
    }

    /**
     * Preview Receipt (HTML view)
     */
    public function previewReceipt($uuid)
    {
        $service = PublicService::where('uuid', $uuid)
            ->with(['desa', 'handler'])
            ->firstOrFail();

        $this->authorizeReceiptAccess($service);

        $trackingUrl = route('public.tracking').'?q='.$service->uuid;
        $qrCode = base64_encode($this->buildSvgQr($trackingUrl, 200));

        $data = [
            'service' => $service,
            'qrCode' => $qrCode,
            'trackingUrl' => $trackingUrl,
            'appProfile' => appProfile(),
        ];

        return $this->applyPrivacyHeaders(response()->view('receipts.service-receipt', $data));
    }

    /**
     * Generate QR Code Image Only
     */
    public function generateQrCode($uuid)
    {
        $service = PublicService::where('uuid', $uuid)->firstOrFail();
        $trackingUrl = route('public.tracking').'?q='.$service->uuid;

        return response($this->buildSvgQr($trackingUrl, 300), 200, [
            'Content-Type' => 'image/svg+xml',
        ]);
    }
}
