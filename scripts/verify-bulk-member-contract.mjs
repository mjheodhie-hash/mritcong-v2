// Source checks only; PHP/PG integration remains mandatory.
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
const read=p=>readFileSync(new URL('../'+p,import.meta.url),'utf8');
const checks=[
 ['database/migrations/2026_12_17_200000_add_bulk_member_verification.php','bulk_email_verification_shape'],
 ['database/migrations/2026_12_17_200000_add_bulk_member_verification.php','verified_bulk_attendance BEFORE INSERT'],
 ['database/migrations/2026_12_17_200000_add_bulk_member_verification.php','Bulk member verification cannot be waived'],
 ['app/Services/BulkMemberVerification.php','hash_equals($p->bulk_email_token_hash,$digest)'],
 ['app/Services/BulkMemberVerification.php',"'bulk_email_token_hash'=>null"],
 ['app/Services/BulkMemberVerification.php','self::cancelPending((int)$p->id)'],
 ['app/Services/IndividualRegistration.php','->invite($registration,$member'],
 ['app/Http/Controllers/RegistrationReviewController.php','->confirm($r,$member'],
 ['app/Services/IndividualAttendance.php','BulkMemberVerification::verified($member)'],
 ['app/Services/CongressDelivery.php','member-verification#token='],
 ['app/Services/ReportingFacts.php','NOT p.bulk_verification_required OR p.bulk_email_verified_at IS NOT NULL'],
 ['app/Http/Controllers/CompetitionController.php','NOT p.bulk_verification_required OR p.bulk_email_verified_at IS NOT NULL'],
 ['app/Services/EvaluationEmailAccess.php','NOT p.bulk_verification_required OR p.bulk_email_verified_at IS NOT NULL'],
 ['resources/views/public/bulk-member-verification.blade.php','history.replaceState'],
 ['resources/views/public/bulk-member-verification.blade.php','@csrf'],
 ['resources/js/pages/admin/registration-review.tsx','Waiting for email verification'],
 ['deploy/release-intent.php','apply-30-after-backup'],
 ['tests/Integration/BulkRegistrationTest.php','verifyBulkMember($members[1],true)'],
];
for(const [file,needle] of checks) assert.ok(read(file).includes(needle),file+': '+needle);
console.log('Bulk member verification source contracts: '+checks.length+' passed. Runtime tests still required.');
