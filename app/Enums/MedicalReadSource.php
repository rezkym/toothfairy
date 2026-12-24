<?php

namespace App\Enums;

/** Jalur baca yang dicatat `view_medical_records` (domains/06-clinical-records/spec.md §4.14). */
enum MedicalReadSource: string
{
    case VisitPage = 'visit_page';
    case PatientFiles = 'patient_files';
    case PatientFollowUps = 'patient_follow_ups';
    case ChangeRequests = 'change_requests';
    case CalendarHistory = 'calendar_history';
    case ToothHistory = 'tooth_history';
}
