<?php

namespace App\Http\Resources;

use App\Models\Attendance;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Attendance
 */
class AttendanceResource extends JsonResource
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
            'employee_id' => $this->employee_id,
            'employee' => EmployeeResource::make($this->whenLoaded('employee')),
            'date' => $this->date->toDateString(),
            'clock_in' => $this->clock_in?->toISOString(),
            'clock_out' => $this->clock_out?->toISOString(),
            'total_hours' => $this->total_hours,
            'status' => $this->status->value,
            'ip_address' => $this->ip_address,
            'device_info' => $this->device_info,
            'notes' => $this->notes,
            'is_manual' => $this->is_manual,
            'created_by' => $this->created_by,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
