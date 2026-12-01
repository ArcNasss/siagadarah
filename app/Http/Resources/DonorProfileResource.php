<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DonorProfileResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'blood_type' => $this->blood_type,
            'rhesus' => $this->rhesus,
            'phone' => $this->phone,
            'birth_date' => $this->birth_date?->toDateString(),
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'location_text' => $this->location_text,
            'cooldown_until' => $this->cooldown_until,
        ];
    }
}
