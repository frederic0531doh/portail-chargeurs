<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\CheckpointResource;
use App\Models\Checkpoint;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CheckpointController extends Controller
{
    /** Points de contrôle et zones définis par l'OIC, par nom : choix de la zone de destination d'un convoi. */
    public function index(): AnonymousResourceCollection
    {
        return CheckpointResource::collection(Checkpoint::query()->orderBy('name')->orderBy('id')->get());
    }
}
