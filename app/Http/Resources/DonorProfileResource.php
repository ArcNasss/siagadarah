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
            'gender' => $this->gender,
            'weight_kg' => $this->weight_kg,
            'district' => $this->whenLoaded('district', fn () => $this->district ? [
                'id' => $this->district->id,
                'name' => $this->district->name,
                'city' => $this->district->city,
                'latitude' => $this->district->latitude,
                'longitude' => $this->district->longitude,
            ] : null),
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'location_text' => $this->location_text,
            'is_available' => $this->is_available,
            'onboarding_step' => $this->onboarding_step,
            'notif_permission' => $this->notif_permission,
            'trust_score' => $this->trust_score,
            'cooldown_until' => $this->cooldown_until,
        ];
    }
}
