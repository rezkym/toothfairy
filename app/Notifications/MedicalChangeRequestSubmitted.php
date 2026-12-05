<?php

namespace App\Notifications;

use App\Models\MedicalChangeRequest;
use Illuminate\Notifications\Notification;

class MedicalChangeRequestSubmitted extends Notification
{
    /** @var array<string, mixed> */
    private readonly array $data;

    public function __construct(MedicalChangeRequest $request)
    {
        $patientName = $request->medicalRecord->visit->patient->name;
        $this->data = [
            'change_request_id' => $request->id, 'patient_name' => $patientName, 'status' => $request->status->value,
            'message' => trans('medical-records.change_request_submitted_notification', ['name' => $patientName]),
        ];
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return $this->data;
    }
}
