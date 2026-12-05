<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CongressEdition extends MritcongModel
{
    protected $table = 'congress_editions';

    protected function casts(): array
    {
        return [
            'edition_number' => 'integer',
            'year' => 'integer',
            'capacity' => 'integer',
            'is_current' => 'boolean',
            'congress_date' => 'immutable_date',
            'legacy_date_range' => 'array',
            'published_at' => 'immutable_datetime',
            'archived_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function editionMemberships(): HasMany
    {
        return $this->hasMany(EditionMembership::class, 'congress_edition_id', 'id');
    }

    public function committeeInvitations(): HasMany
    {
        return $this->hasMany(CommitteeInvitation::class, 'congress_edition_id', 'id');
    }

    public function privacyPolicies(): HasMany
    {
        return $this->hasMany(PrivacyPolicy::class, 'congress_edition_id', 'id');
    }

    public function privacyAcknowledgments(): HasMany
    {
        return $this->hasMany(PrivacyAcknowledgment::class, 'congress_edition_id', 'id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'congress_edition_id', 'id');
    }

    public function brandingVersions(): HasMany
    {
        return $this->hasMany(BrandingVersion::class, 'congress_edition_id', 'id');
    }

    public function editionSettings(): HasMany
    {
        return $this->hasMany(EditionSetting::class, 'congress_edition_id', 'id');
    }

    public function registrations(): HasMany
    {
        return $this->hasMany(Registration::class, 'congress_edition_id', 'id');
    }

    public function paymentTransactions(): HasMany
    {
        return $this->hasMany(PaymentTransaction::class, 'congress_edition_id', 'id');
    }

    public function paymentAllocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class, 'congress_edition_id', 'id');
    }

    public function evaluationVersions(): HasMany
    {
        return $this->hasMany(EvaluationVersion::class, 'congress_edition_id', 'id');
    }

    public function evaluationAccessExtensions(): HasMany
    {
        return $this->hasMany(EvaluationAccessExtension::class, 'congress_edition_id', 'id');
    }

    public function evaluationSubmissions(): HasMany
    {
        return $this->hasMany(EvaluationSubmission::class, 'congress_edition_id', 'id');
    }

    public function certificateTemplates(): HasMany
    {
        return $this->hasMany(CertificateTemplate::class, 'congress_edition_id', 'id');
    }

    public function certificates(): HasMany
    {
        return $this->hasMany(Certificate::class, 'congress_edition_id', 'id');
    }

    public function emailTemplateVersions(): HasMany
    {
        return $this->hasMany(EmailTemplateVersion::class, 'congress_edition_id', 'id');
    }

    public function emailMessages(): HasMany
    {
        return $this->hasMany(EmailMessage::class, 'congress_edition_id', 'id');
    }

    public function competitions(): HasMany
    {
        return $this->hasMany(Competition::class, 'congress_edition_id', 'id');
    }

    public function competitionVersions(): HasMany
    {
        return $this->hasMany(CompetitionVersion::class, 'congress_edition_id', 'id');
    }

    public function competitionRegistrations(): HasMany
    {
        return $this->hasMany(CompetitionRegistration::class, 'congress_edition_id', 'id');
    }

    public function competitionMembers(): HasMany
    {
        return $this->hasMany(CompetitionMember::class, 'congress_edition_id', 'id');
    }

    public function competitionPaymentAllocations(): HasMany
    {
        return $this->hasMany(CompetitionPaymentAllocation::class, 'congress_edition_id', 'id');
    }

    public function qrCredentials(): HasMany
    {
        return $this->hasMany(QrCredential::class, 'congress_edition_id', 'id');
    }

    public function attendanceScanRequests(): HasMany
    {
        return $this->hasMany(AttendanceScanRequest::class, 'congress_edition_id', 'id');
    }

    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class, 'congress_edition_id', 'id');
    }

    public function scopeCurrent(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('is_current'), true)->where($this->qualifyColumn('status'), 'published');
    }
}
