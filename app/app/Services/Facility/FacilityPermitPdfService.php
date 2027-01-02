<?php

namespace App\Services\Facility;

use App\Models\FacilityBooking;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\Response;

class FacilityPermitPdfService
{
    public function buildSvgQr(string $content, int $size = 180): string
    {
        $renderer = new ImageRenderer(
            new RendererStyle($size),
            new SvgImageBackEnd
        );

        return (new Writer($renderer))->writeString($content, 'UTF-8', ErrorCorrectionLevel::H());
    }

    public function downloadPermit(FacilityBooking $booking): Response
    {
        $booking->loadMissing(['facility', 'desa', 'decider']);
        $verifyUrl = route('public.fasilitas.verify', $booking->uuid);
        $qrSvgBase64 = base64_encode($this->buildSvgQr($verifyUrl, 180));

        $pdf = Pdf::loadView('public.fasilitas.pdf-permit', [
            'booking' => $booking,
            'qrSvgBase64' => $qrSvgBase64,
            'verifyUrl' => $verifyUrl,
            'appProfile' => appProfile(),
        ])->setPaper('a4', 'portrait');

        $filename = 'Bukti_Izin_Fasilitas_'.$booking->booking_code.'.pdf';
        $response = $pdf->download($filename);

        return $this->applyPrivacyHeaders($response);
    }

    public function applyPrivacyHeaders(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, private');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }
}
