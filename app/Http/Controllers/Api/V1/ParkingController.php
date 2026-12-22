<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\ParkingResource;
use App\Support\Field\FieldRequestFields;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ParkingController extends Controller
{
    /**
     * Parcs de stationnement ouverts et places disponibles (`null` tant que la capacité n'est pas fournie par l'OIC).
     *
     * @unauthenticated
     */
    public function index(): AnonymousResourceCollection
    {
        return ParkingResource::collection(FieldRequestFields::activeParkings()->orderBy('site')->orderBy('name')->get());
    }
}
