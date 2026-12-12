<?php

namespace App\Http\Requests\Flight;

class FlightWaypointReplaceRequest extends FlightWaypointRequest
{
    public function rules(): array
    {
        return ['waypoints' => ['present', 'array', 'list', 'max:1000']] + parent::rules();
    }
}
