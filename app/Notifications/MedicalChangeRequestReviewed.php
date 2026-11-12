<?php

namespace App\Notifications;

use App\Enums\ChangeRequestStatus;
use App\Models\MedicalChangeRequest;
use Illuminate\Notifications\Notification;
use LogicException;

class MedicalChangeRequestReviewed extends Notification
{
    /** @var array<string, mixed> */
    private readonly array $data;

    public function __construct(MedicalChangeRequest $request)
    {
        $messageKey = match ($request->status) {
            ChangeRequestStatus::Pending => throw new LogicException('A pending medical change request has not been reviewed.'),
            ChangeRequestStatus::Approved => 'medical-records.change_request_approved_notification',
            ChangeRequestStatus::Rejected => 'medical-records.change_request_rejected_notification',
            ChangeRequestStatus::Conflict => 'medical-records.change_request_conflict_notification',
        };
        $patientName = $request->medicalRecord->visit->patient->name;
        $this->data = [
            'change_request_id' => $request->id, 'patient_name' => $patientName, 'status' => $request->status->value,
            'message' => trans($messageKey, ['name' => $patientName]),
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
