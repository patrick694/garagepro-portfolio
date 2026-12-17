<?php

declare(strict_types=1);

namespace GaragePro\Controllers;

use GaragePro\Validators\CarHotelValidator;

class CarHotelController extends ResourceController
{
    protected string $table = 'car_hotel_spots';
    protected ?string $validatorClass = CarHotelValidator::class;
    protected string $entityName = 'Car Hotel Plaats';
    protected string $resourceName = 'car_hotel';
    protected array $filterableColumns = ['type', 'status'];
    protected array $searchColumns = ['number', 'customer_name', 'vehicle_info'];
    protected array $allowedColumns = [
        'number', 'type', 'status', 'price',
        'customer_name', 'vehicle_info', 'occupied_since',
    ];
}
