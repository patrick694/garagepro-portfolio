<?php

declare(strict_types=1);

namespace GaragePro\Utils;

/**
 * Login-throttling (GP-065): drie tellers per venster in plaats
 * van de oude IP- (5/5min) en e-mailteller (10/5min) die na een
 * geslaagde login volledig gereset werden.
 *
 * Problemen daarmee:
 * - Password spraying: wie één geldig account had, reset­te de
 *   IP-teller bij elke geslaagde login en kon onbeperkt in
 *   batches van 4 tegen andere accounts blijven proberen.
 * - Lockout-DoS: 10 foute pogingen tegen één e-mailadres vanaf
 *   willekeurige IPs sloten het slachtoffer overal buiten; 5 per
 *   IP sloot een hele garage achter één NAT-IP buiten.
 *
 * Nu:
 * - Paar-teller (IP+e-mail, strak): brute force vanaf één IP
 *   tegen één account stopt snel; het slachtoffer vanaf het
 *   eigen IP heeft een eigen paar-teller en merkt er niets van.
 *   Alleen deze teller reset na een geslaagde login.
 * - IP-teller (ruim, reset nooit): spraying over accounts heen
 *   blijft per IP begrensd, ook met geldige logins tussendoor;
 *   een gedeeld garage-IP heeft ruimte voor legitieme logins.
 * - E-mailteller (ruim, reset nooit): gedistribueerde aanval
 *   tegen één account loopt tegen een plafond, maar een
 *   aanvaller moet er veel meer pogingen voor doen dan vroeger
 *   om het slachtoffer te raken.
 * - Progressieve vertraging zodra paar- of e-mailpogingen
 *   oplopen, zodat volhouden steeds trager wordt in plaats van
 *   alleen een harde blokkade aan het einde.
 */
final class LoginThrottle
{
    public const WINDOW_SECONDS = 300;
    public const PAIR_MAX = 5;
    public const IP_MAX = 20;
    public const EMAIL_MAX = 20;

    /**
     * @return array{ip: string, email: string, pair: string}
     */
    public static function keys(string $prefix, string $ip, string $email): array
    {
        $email = strtolower(trim($email));
        return [
            'ip' => "{$prefix}:{$ip}",
            'email' => "{$prefix}-email:{$email}",
            'pair' => "{$prefix}-pair:{$ip}:{$email}",
        ];
    }

    /**
     * Aantal pogingen inclusief de huidige, afgeleid uit de
     * remaining-waarde van RateLimiter::check().
     */
    public static function attempts(int $max, int $remaining): int
    {
        return max(1, $max - max(0, $remaining));
    }

    /**
     * Progressieve vertraging in seconden vóór de
     * wachtwoordcontrole: eerste pogingen direct, daarna
     * oplopend tot een cap van 2 seconden.
     */
    public static function delaySeconds(int $pairAttempts, int $emailAttempts): float
    {
        $pairLevel = max(0, $pairAttempts - 2);
        $emailLevel = intdiv(max(0, $emailAttempts - 9), 3);
        $level = max($pairLevel, $emailLevel);
        if ($level === 0) {
            return 0.0;
        }
        return min(2.0, 0.25 * (2 ** ($level - 1)) * 2);
    }

    public static function sleep(float $seconds): void
    {
        if ($seconds > 0.0) {
            usleep((int) ($seconds * 1_000_000));
        }
    }
}
