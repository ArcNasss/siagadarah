<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'role' => $this->role,
            'is_active' => $this->is_active,
            'created_at' => $this->created_at,
            'donor_profile' => $this->whenLoaded(
                'donorProfile',
                fn () => $this->donorProfile ? DonorProfileResource::make($this->donorProfile) : null,
            ),
            'nakes_profile' => $this->whenLoaded(
                'nakesProfile',
                fn () => $this->nakesProfile ? NakesProfileResource::make($this->nakesProfile) : null,
            ),
            'staff' => $this->when(
                $this->role === 'nakes' && $this->relationLoaded('hospitalStaff'),
                fn () => $this->hospitalStaff ? HospitalStaffResource::make($this->hospitalStaff) : null,
            ),
            'hospital' => $this->when(
                $this->role === 'nakes' && $this->relationLoaded('hospitalStaff'),
                fn () => $this->hospitalStaff?->hospital
                    ? HospitalResource::make($this->hospitalStaff->hospital)
                    : null,
            ),
        ];
    }
}
