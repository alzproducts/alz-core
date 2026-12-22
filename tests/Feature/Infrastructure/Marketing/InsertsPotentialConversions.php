<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Marketing;

use App\Domain\ContactSubmission\Enums\ActionStatus;
use App\Domain\ContactSubmission\Enums\ActionType;
use App\Domain\ContactSubmission\Enums\ContactReason;
use App\Domain\ContactSubmission\Enums\PotentialConversionSource;
use App\Infrastructure\Marketing\Models\PotentialConversionAnnotationModel;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

trait InsertsPotentialConversions
{
    private int $trackingNumberSequence = 0;

    private function insertLead(
        PotentialConversionSource $source = PotentialConversionSource::Form,
        ?ActionStatus $lead = null,
        ?ActionStatus $quote = null,
        ?bool $isPotentialQuote = null,
        bool $dismissed = false,
    ): string {
        $id = match ($source) {
            PotentialConversionSource::Form => $this->insertFormLead($lead, $quote),
            PotentialConversionSource::Call => $this->insertCallLead($lead),
        };

        if ($isPotentialQuote !== null || $dismissed) {
            PotentialConversionAnnotationModel::query()->insert([
                'source_id' => $id,
                'is_potential_quote' => $isPotentialQuote,
                'dismissed_at' => $dismissed ? CarbonImmutable::now() : null,
            ]);
        }

        return $id;
    }

    private function insertFormLead(?ActionStatus $lead, ?ActionStatus $quote): string
    {
        $id = Str::uuid()->toString();
        DB::table('public_ingest.contact_submissions')->insert([
            'id' => $id,
            'name' => 'Dashboard Test',
            'email' => 'dashboard-test@example.com',
            'reason' => ContactReason::QuotationRequest->value,
            'message' => 'Seeded by InsertsPotentialConversions',
            'client_timestamp' => CarbonImmutable::now(),
            'ip_address' => '127.0.0.1',
            'gclid' => 'CjwKCAjwTestGclid12345',
        ]);

        foreach ([ActionType::LeadReceived->value => $lead, ActionType::QuoteIssued->value => $quote] as $type => $status) {
            if ($status !== null) {
                DB::table('customer_service.contact_submission_actions')->insert([
                    'contact_submission_id' => $id,
                    'action_type' => $type,
                    'ad_platform' => 'google',
                    'status' => $status->value,
                ]);
            }
        }

        return $id;
    }

    private function insertCallLead(?ActionStatus $lead): string
    {
        $visitId = Str::uuid()->toString();
        $trackingNumber = \sprintf('+447999%06d', ++$this->trackingNumberSequence);

        DB::table('customer_service.call_tracking_visits')->insert([
            'id' => $visitId,
            'marketing_consent_granted' => true,
            'tracking_number_shown' => $trackingNumber,
            'ip_address' => '127.0.0.1',
            'created_at' => CarbonImmutable::now()->subHour(),
            'gclid' => 'CjwKCAjwTestGclid12345',
        ]);
        $callId = $this->insertCall($trackingNumber);
        if ($lead !== null) {
            DB::table('customer_service.call_tracking_actions')->insert([
                'call_tracking_visit_id' => $visitId,
                'call_tracking_call_id' => $callId,
                'ad_platform' => 'google',
                'status' => $lead->value,
            ]);
        }

        return $callId;
    }

    private function insertSecondCallOnVisitOf(string $callId): string
    {
        $trackingNumber = DB::table('customer_service.call_tracking_calls')->where('id', $callId)->value('tracking_number_dialled');
        self::assertIsString($trackingNumber);

        return $this->insertCall($trackingNumber);
    }

    private function insertCall(string $trackingNumber): string
    {
        $callId = Str::uuid()->toString();
        DB::table('customer_service.call_tracking_calls')->insert([
            'id' => $callId,
            'call_sid' => 'CA' . \str_replace('-', '', $callId),
            'tracking_number_dialled' => $trackingNumber,
            'caller_phone_number' => '+447911123456',
            'call_status' => 'initiated',
            'created_at' => CarbonImmutable::now(),
        ]);

        return $callId;
    }
}
