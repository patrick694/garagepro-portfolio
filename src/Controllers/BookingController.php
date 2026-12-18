<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Core\Controller;
use GaragePro\Core\Database;
use GaragePro\Core\Response;
use GaragePro\Services\OnlineBookingService;
use GaragePro\Utils\RateLimiter;
use GaragePro\Utils\SecurityHelper;

/**
 * BookingController — online boeken (v41).
 *
 *   GET  /api/v1/public/booking/slots?date=JJJJ-MM-DD (publiek)
 *        → {date, slots: [{start, end, available, remaining}]}
 *   POST /api/v1/public/booking (publiek, honeypot + rate-limit)
 *        {date, start, name, email, phone, license_plate, service,
 *         notes?, website(honeypot)} → 201 {booking_id, status:'pending'}
 *        409 slot vol/dubbel, 422 validatie, 429 rate-limit
 *   GET  /api/v1/bookings?status=pending (staff) → lijst
 *   PUT  /api/v1/bookings/{id} (staff) {status: confirmed|rejected|cancelled}
 */
class BookingController extends Controller
{
    private function service(): OnlineBookingService
    {
        return new OnlineBookingService(Database::getInstance());
    }

    /** @return array{enabled: bool, open: string, close: string, slot_minutes: int, capacity: int} */
    private function settings(): array
    {
        $company = Database::fetchOne('SELECT * FROM company_settings WHERE id = 1') ?: [];
        return OnlineBookingService::settings($company);
    }

    public function slots(): Response
    {
        $ip = SecurityHelper::getClientIp();
        [$allowed, , $retryAfter] = RateLimiter::check("public-booking-slots:{$ip}", 120, 300);
        if (!$allowed) {
            return $this->rateLimited($retryAfter);
        }
        $date = $this->getRequest()->getQuery('date');
        if (!is_string($date) || !OnlineBookingService::isValidDate($date)) {
            return $this->error(
                'Queryparameter date is verplicht (JJJJ-MM-DD)',
                'VALIDATION_ERROR',
                [],
                422
            );
        }
        $settings = $this->settings();
        $slots = OnlineBookingService::slotsForDate(
            $date,
            $settings,
            $settings['enabled'] ? $this->service()->occupancy($date, $settings) : []
        );
        return $this->success([
            'date' => $date,
            'booking_enabled' => $settings['enabled'],
            'slots' => array_map(static fn(array $slot): array => [
                'start' => $slot['start'],
                'end' => $slot['end'],
                'available' => $slot['available'],
                'remaining' => $slot['remaining'],
            ], $slots),
        ]);
    }

    public function create(): Response
    {
        $ip = SecurityHelper::getClientIp();
        [$allowed, , $retryAfter] = RateLimiter::check("public-booking:{$ip}", 5, 3600);
        if (!$allowed) {
            return $this->rateLimited($retryAfter);
        }
        $data = $this->getRequest()->getJson();
        if ($unknownError = $this->unknownFieldsError($data, OnlineBookingService::FIELDS)) {
            return $unknownError;
        }
        $errors = OnlineBookingService::validate($data);
        if ($errors !== []) {
            return $this->validationError($errors);
        }
        $settings = $this->settings();
        if (!$settings['enabled']) {
            return $this->error(
                'Online boeken is momenteel niet beschikbaar',
                'BOOKING_DISABLED',
                [],
                409
            );
        }
        // Extra rate-limit per e-mailadres tegen spam met wisselende IP's.
        $email = strtolower(trim((string) $data['email']));
        [$emailAllowed, , $emailRetry] = RateLimiter::check("public-booking-email:{$email}", 3, 3600);
        if (!$emailAllowed) {
            return $this->rateLimited($emailRetry);
        }
        $result = $this->service()->create($data, $settings, $ip);
        return match ($result['status']) {
            'ok' => $this->success([
                'booking_id' => $result['booking_id'],
                'status' => 'pending',
                'date' => trim((string) $data['date']),
                'start' => trim((string) $data['start']),
                'end' => $result['end'] ?? null,
            ], 201),
            'duplicate' => $this->error(
                'Er bestaat al een boeking voor dit e-mailadres op dit tijdstip',
                'BOOKING_DUPLICATE',
                [],
                409
            ),
            'invalid_slot' => $this->error(
                'Dit tijdstip is geen geldig boekingsslot',
                'VALIDATION_ERROR',
                [],
                422
            ),
            default => $this->error(
                'Dit tijdstip is volzet; kies een ander slot',
                'BOOKING_FULL',
                [],
                409
            ),
        };
    }

    /** GET /api/v1/bookings — staff-lijst (receptie/admin). */
    public function index(): Response
    {
        $this->requirePermission('booking', 'index');
        $status = $this->getRequest()->getQuery('status');
        if ($status !== null && !in_array($status, OnlineBookingService::STATUSES, true)) {
            return $this->error(
                'status moet een van zijn: ' . implode(', ', OnlineBookingService::STATUSES),
                'VALIDATION_ERROR',
                [],
                422
            );
        }
        $sql = 'SELECT id, booking_date, start_time, end_time, name, email, phone,
                       license_plate, service, notes, status, created_at
                FROM online_bookings';
        $params = [];
        if ($status !== null) {
            $sql .= ' WHERE status = ?';
            $params[] = $status;
        }
        $sql .= ' ORDER BY booking_date ASC, start_time ASC, id ASC LIMIT 500';
        $items = array_map(static fn(array $row): array => [
            'booking_id' => (int) $row['id'],
            'date' => $row['booking_date'],
            'start' => substr((string) $row['start_time'], 0, 5),
            'end' => substr((string) $row['end_time'], 0, 5),
            'name' => $row['name'],
            'email' => $row['email'],
            'phone' => $row['phone'],
            'license_plate' => $row['license_plate'],
            'service' => $row['service'],
            'notes' => $row['notes'],
            'status' => $row['status'],
            'created_at' => $row['created_at'],
        ], Database::fetchAll($sql, $params));
        return $this->success(['items' => $items, 'total' => count($items)]);
    }

    /** PUT /api/v1/bookings/{id} — bevestigen/weigeren/annuleren. */
    public function update(): Response
    {
        $this->requirePermission('booking', 'update');
        $id = (int) $this->getRequest()->getParam('id');
        $data = $this->getRequest()->getJson();
        if ($unknownError = $this->unknownFieldsError($data, ['status'])) {
            return $unknownError;
        }
        $status = is_string($data['status'] ?? null) ? $data['status'] : '';
        if (!in_array($status, ['confirmed', 'rejected', 'cancelled'], true)) {
            return $this->error(
                'status moet confirmed, rejected of cancelled zijn',
                'VALIDATION_ERROR',
                [],
                422
            );
        }
        $booking = Database::fetchOne(
            'SELECT id, status FROM online_bookings WHERE id = ? LIMIT 1',
            [$id]
        );
        if (!$booking) {
            return $this->notFound('Boeking niet gevonden');
        }
        if (in_array($booking['status'], ['rejected', 'cancelled'], true)) {
            return $this->error(
                'Een geweigerde of geannuleerde boeking kan niet meer gewijzigd worden',
                'BOOKING_FINAL',
                [],
                409
            );
        }
        Database::execute(
            'UPDATE online_bookings SET status = ?, updated_at = NOW() WHERE id = ?',
            [$status, $id]
        );
        return $this->success(['booking_id' => $id, 'status' => $status]);
    }

    private function rateLimited(int $retryAfter): Response
    {
        return $this->error(
            'Te veel verzoeken. Probeer later opnieuw.',
            'RATE_LIMITED',
            ['retry_after' => $retryAfter],
            429
        )->setHeader('Retry-After', (string) $retryAfter);
    }
}
