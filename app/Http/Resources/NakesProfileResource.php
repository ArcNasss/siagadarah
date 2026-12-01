<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class NakesProfileResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'verification_status' => $this->verification_status,
            'str_available' => filled($this->str_path),
            'reviewed_at' => $this->reviewed_at,
            'rejection_reason' => $this->rejection_reason,
            'user' => $this->whenLoaded(
                'user',
                fn () => UserResource::make($this->user),
            ),
        ];
    }
}
