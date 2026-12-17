<?php

declare(strict_types=1);

namespace GaragePro\Models\DTOs;

/**
 * Supplier Data Transfer Object — Uitgebreid V2
 *
 * Bevat alle velden die overeenkomen met de suppliers-tabel in MariaDB
 * en het Leverancier-formulier in de frontend.
 */
class SupplierDTO
{
    public function __construct(
        public ?int $id = null,
        public ?string $supplier_number = null,
        public ?string $name = null,
        public ?string $contact_person = null,
        public ?string $email = null,
        public ?string $email_invoicing = null,
        public ?string $email_orders = null,
        public ?string $phone = null,
        public ?string $phone2 = null,
        public ?string $mobile = null,
        public ?string $website = null,
        public ?string $address = null,
        public ?string $postal_code = null,
        public ?string $city = null,
        public ?string $country = 'België',
        public ?string $language = 'Nederlands',
        public ?string $vat_number = null,
        public ?float $vat_percentage = 21.00,
        public ?string $customer_number = null,
        public ?string $iban = null,
        public ?string $category = 'onderdelen',
        public ?string $result_account = null,
        public ?bool $hide_prices_on_order = false,
        public ?float $avg_delivery_days = null,
        public ?int $payment_terms = 30,
        public ?float $minimum_order_amount = 0.00,
        public ?string $status = 'actief',
        public ?bool $is_active = true,
        public ?string $notes = null,
        public ?string $created_at = null,
        public ?string $updated_at = null,
    ) {
    }

    public function toArray(): array
    {
        $reflect = new \ReflectionClass($this);
        $properties = $reflect->getProperties();

        $array = [];
        foreach ($properties as $property) {
            $value = $this->{$property->getName()};
            if ($value !== null) {
                $array[$property->getName()] = $value;
            }
        }

        return $array;
    }

    public static function fromArray(array $data): self
    {
        return new self(
            id: $data['id'] ?? null,
            supplier_number: $data['supplier_number'] ?? null,
            name: $data['name'] ?? null,
            contact_person: $data['contact_person'] ?? null,
            email: $data['email'] ?? null,
            email_invoicing: $data['email_invoicing'] ?? null,
            email_orders: $data['email_orders'] ?? null,
            phone: $data['phone'] ?? null,
            phone2: $data['phone2'] ?? null,
            mobile: $data['mobile'] ?? null,
            website: $data['website'] ?? null,
            address: $data['address'] ?? null,
            postal_code: $data['postal_code'] ?? null,
            city: $data['city'] ?? null,
            country: $data['country'] ?? 'België',
            language: $data['language'] ?? 'Nederlands',
            vat_number: $data['vat_number'] ?? null,
            vat_percentage: isset($data['vat_percentage']) ? (float)$data['vat_percentage'] : 21.00,
            customer_number: $data['customer_number'] ?? null,
            iban: $data['iban'] ?? null,
            category: $data['category'] ?? 'onderdelen',
            result_account: $data['result_account'] ?? null,
            hide_prices_on_order: (bool)($data['hide_prices_on_order'] ?? false),
            avg_delivery_days: isset($data['avg_delivery_days']) ? (float)$data['avg_delivery_days'] : null,
            payment_terms: isset($data['payment_terms']) ? (int)$data['payment_terms'] : 30,
            minimum_order_amount: isset($data['minimum_order_amount']) ? (float)$data['minimum_order_amount'] : 0.00,
            status: $data['status'] ?? 'actief',
            is_active: (bool)($data['is_active'] ?? true),
            notes: $data['notes'] ?? null,
            created_at: $data['created_at'] ?? null,
            updated_at: $data['updated_at'] ?? null,
        );
    }
}
