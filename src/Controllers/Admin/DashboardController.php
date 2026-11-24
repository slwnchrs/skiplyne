<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Helpers\Flash;
use App\Helpers\HttpException;
use App\Helpers\Request;
use App\Helpers\Response;
use App\Helpers\Sanitizer;
use App\Helpers\View;
use App\Models\Order;
use App\Models\ServiceShift;
use App\Models\Setting;
use InvalidArgumentException;
use Throwable;

/**
 * Admin dashboard: headline figures, the sales graph, the service shift form
 * and the admin-uploaded cashless QR code.
 */
final class DashboardController
{
    private Order $orders;
    private ServiceShift $shifts;
    private Setting $settings;

    public function __construct(?Order $orders = null, ?ServiceShift $shifts = null, ?Setting $settings = null)
    {
        $this->orders = $orders ?? new Order();
        $this->shifts = $shifts ?? new ServiceShift();
        $this->settings = $settings ?? new Setting();
    }

    /** Render the dashboard for today. */
    public function index(Request $request): Response
    {
        $today = date('Y-m-d');

        return View::page('admin.dashboard', [
            'stats' => $this->orders->dashboardStats($today),
            'recentOrders' => $this->orders->todayOrders($today),
            'trend' => $this->orders->salesTrend(7),
            'shift' => $this->shifts->forDate($today),
            'qrImage' => $this->settings->get(Setting::QR_IMAGE),
            'today' => $today,
        ], [
            'title' => 'Dashboard',
            'body_class' => 'page-admin',
        ]);
    }

    /** Record the start/end of today's service shift. */
    public function saveShift(Request $request): Response
    {
        $this->verifyCsrf($request);

        $date = ServiceShift::normaliseDate($request->input('shift_date', date('Y-m-d')));

        try {
            $this->shifts->save(
                $date,
                $request->input('started_at', ''),
                $request->input('ended_at', '')
            );
            Flash::success('Shift times for ' . date('j M Y', strtotime($date)) . ' were saved.');
        } catch (InvalidArgumentException $exception) {
            Flash::error($exception->getMessage());
        } catch (Throwable $exception) {
            Flash::error('The shift times could not be saved. Please try again.');
        }

        return Response::redirect('/admin');
    }

    /** Upload or replace the QR image used for cashless payments. */
    public function uploadQr(Request $request): Response
    {
        $this->verifyCsrf($request);

        $upload = $request->file('qr_image');
        $error = null;
        $path = null;

        if ($upload === null || (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            $error = 'Choose a QR image to upload.';
        } else {
            [$path, $error] = $this->storeQr($upload);
        }

        if ($error !== null) {
            Flash::error($error);

            return Response::redirect('/admin');
        }

        $old = $this->settings->get(Setting::QR_IMAGE);
        $this->settings->set(Setting::QR_IMAGE, $path);

        if ($old !== null && $old !== $path) {
            $this->deleteQr($old);
        }

        Flash::success('The cashless payment QR was uploaded.');

        return Response::redirect('/admin');
    }

    /** Remove the stored QR image. */
    public function removeQr(Request $request): Response
    {
        $this->verifyCsrf($request);

        $old = $this->settings->get(Setting::QR_IMAGE);

        if ($old !== null) {
            $this->deleteQr($old);
        }

        $this->settings->forget(Setting::QR_IMAGE);
        Flash::success('The cashless payment QR was removed.');

        return Response::redirect('/admin');
    }

    /** Verify the per-session CSRF token. */
    private function verifyCsrf(Request $request): void
    {
        if (!Sanitizer::verifyRequest($request)) {
            throw new HttpException(419, 'Your session expired. Please refresh and try again.');
        }
    }

    /**
     * @param array<string, mixed> $file
     * @return array{0: string|null, 1: string|null}
     */
    private function storeQr(array $file): array
    {
        if ((int) ($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            return [null, 'The QR upload failed. Please try again.'];
        }

        $tmp = (string) ($file['tmp_name'] ?? '');

        if ($tmp === '' || !is_uploaded_file($tmp)) {
            return [null, 'The QR upload could not be verified.'];
        }

        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($tmp);
        $allowed = config('app.uploads.allowed_mimes', []);
        $extension = is_array($allowed) && isset($allowed[$mime]) ? $allowed[$mime] : null;

        if ($extension === null) {
            return [null, 'Use a JPG, PNG, WebP or GIF QR image.'];
        }

        $directory = public_path('assets/uploads/qr');

        if (!is_dir($directory) && !@mkdir($directory, 0775, true)) {
            return [null, 'The server cannot store the QR image.'];
        }

        $filename = 'qr-' . date('Ymd') . '-' . bin2hex(random_bytes(8)) . '.' . $extension;
        $destination = rtrim($directory, '/\\') . DIRECTORY_SEPARATOR . $filename;

        if (!move_uploaded_file($tmp, $destination)) {
            return [null, 'The QR image could not be saved.'];
        }

        @chmod($destination, 0644);

        return ['assets/uploads/qr/' . $filename, null];
    }

    /** Delete an uploaded QR, refusing paths outside the QR directory. */
    private function deleteQr(?string $path): void
    {
        if ($path === null) {
            return;
        }

        $normalised = ltrim(str_replace('\\', '/', $path), '/');

        if (!str_starts_with($normalised, 'assets/uploads/qr/')) {
            return;
        }

        $file = realpath(public_path($normalised));
        $base = realpath(public_path('assets/uploads/qr'));

        if (
            $file !== false && $base !== false
            && str_starts_with($file, $base . DIRECTORY_SEPARATOR)
            && is_file($file)
        ) {
            @unlink($file);
        }
    }
}
