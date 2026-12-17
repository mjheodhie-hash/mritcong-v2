-- Fictional dashboard data for the authorized disposable current 9th edition ONLY.
-- After the 30th migration (Phase 26), in the restricted maintenance window, with email disabled
-- and all writers stopped: execute the entire file as one transaction, preceded by
-- BEGIN; SET LOCAL mritcong.demo_seed_confirmation = 'current-9th-disposable-only';
-- and followed by COMMIT; (or ROLLBACK for a trial).
-- Do not use this edition subsequently for genuine registrations or financial records.
DO $dashboard_seed$
DECLARE
    admin_id bigint; edition_id bigint; setting_id bigint; setting_version integer; promotion_basis text; ind_base bigint; bulk_base bigint; comp_base bigint;
    school record; school_id bigint; school_name text; school_address text; school_is_high boolean;
    reg_id bigint; person_id bigint; transaction_id bigint; scan_id bigint;
    contest_id bigint; version_id bigint; entry_id bigint;
    member record; picked record;
    r integer; j integer; school_index integer; n integer;
    slots integer; faculty_count integer; member_count integer; position_no integer;
    reg_kind text; state text; reg_ref text; fullname text; role_name text;
    contact text; contact_mail text; phone text; person_mail text; fee bigint := 50000;
    event_day date := DATE '2026-12-15';
    event_at timestamptz; submitted timestamptz; reviewed timestamptz; present_at timestamptz;
    schools bigint[] := ARRAY[]::bigint[];
    first_names text[] := ARRAY['Andrea Mae','John Carlo','Alyssa Nicole','Mark Anthony','Patricia Anne','Gabriel Luis','Jasmine Joy','Rafael Miguel','Camille Rose','Daniel James','Sofia Marie','Joshua Benedict','Bianca Isabel','Nathaniel Jose','Clarissa Faith','Christian Paul','Katrina Louise','Emmanuel David','Angelica Grace','Vincent Matthew','Leah Christine','Adrian Francis','Reina Mae','Paolo Andres'];
    surnames text[] := ARRAY['Reyes','Santos','Garcia','Mendoza','Ramos','Bautista','Dela Cruz','Villanueva','Flores','Gonzales','Torres','Castillo','Manalo','Navarro','Salazar','Aguilar','Rivera','Mercado','Cabrera','Aquino','Soriano','Valdez','Rosales','Domingo'];
    expected_reg integer := 72; expected_people integer := 0;
    actual_reg bigint; actual_approved bigint; actual_present bigint;
    actual_entries bigint; actual_members bigint; actual_money bigint;
BEGIN
    IF current_setting('mritcong.demo_seed_confirmation',true) IS DISTINCT FROM 'current-9th-disposable-only'
       OR current_database() NOT IN ('postgres','mritcong_demo','mritcong_testing') THEN
        RAISE EXCEPTION 'Explicit disposable 9th-edition confirmation and approved database name required.';
    END IF;
    PERFORM set_config('lock_timeout','5s',true);
    PERFORM pg_advisory_xact_lock(260613, 27024);
    LOCK TABLE public.congress_editions, public.edition_settings, public.registrations,
        public.participants, public.competitions, public.competition_registrations,
        public.competition_members, public.attendance_records,
        public.evaluation_submissions, public.certificates, public.payment_transactions,
        public.payment_allocations, public.competition_payment_allocations,
        public.registration_counters, public.registration_email_verifications,
        public.email_messages, public.jobs, public.attendee_identities,
        public.competition_versions, public.institutions,
        public.edition_institutions, public.privacy_acknowledgments, public.attendance_scan_requests,
        public.competition_amendments, public.audit_logs IN ACCESS EXCLUSIVE MODE;
    IF (SELECT array_agg(migration::text ORDER BY migration COLLATE "C") FROM public.migrations) IS DISTINCT FROM ARRAY[
           '0001_01_01_000000_create_users_table',
           '0001_01_01_000001_create_cache_table',
           '0001_01_01_000002_create_jobs_table',
           '2025_08_14_170933_add_two_factor_columns_to_users_table',
           '2026_12_01_153043_create_mritcong_core_foundation',
           '2026_12_01_153705_create_mritcong_security_foundation',
           '2026_12_01_154443_create_mritcong_configuration_foundation',
           '2026_12_01_155517_create_mritcong_registration_foundation',
           '2026_12_01_160044_create_mritcong_attendance_foundation',
           '2026_12_01_161643_create_mritcong_competition_foundation',
           '2026_12_01_162137_create_mritcong_evaluation_certificate_foundation',
           '2026_12_01_162726_create_mritcong_email_foundation',
           '2026_12_02_123500_add_personnel_session_generation',
           '2026_12_06_060000_use_single_congress_date',
           '2026_12_06_070000_allow_free_participant_registration',
           '2026_12_06_080000_add_preferred_certificate_name',
           '2026_12_06_090000_add_certificate_delivery_verification',
           '2026_12_06_100000_allow_unverified_certificate_email_correction',
           '2026_12_06_110000_create_registration_email_verifications',
           '2026_12_06_120000_add_shared_evaluation_email_access',
           '2026_12_11_030000_allow_personal_bulk_qr_credentials',
           '2026_12_11_040000_add_tracking_email_verification',
           '2026_12_11_050000_add_structured_attendee_details',
           '2026_12_13_030000_add_automatic_registration_availability',
           '2026_12_13_040000_create_attendee_identities',
           '2026_12_13_120000_create_snack_claims',
           '2026_12_16_200000_create_competition_amendments',
           '2026_12_17_100000_remove_retired_snack_tracking',
           '2026_12_17_200000_add_bulk_member_verification',
           '2026_12_18_000000_consolidate_retired_tables'
       ]::text[]
       OR to_regclass('public.competition_amendments') IS NULL
       OR to_regclass('public.snack_claims') IS NOT NULL
       OR to_regclass('public.competition_attendee_identities') IS NOT NULL
       OR to_regclass('public.email_attachments') IS NOT NULL
       OR to_regclass('public.job_batches') IS NOT NULL
       OR to_regclass('public.evaluation_access_extensions') IS NOT NULL
       OR EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema='public'
           AND ((table_name='competition_versions' AND column_name='entry_capacity')
             OR (table_name='evaluation_submissions' AND column_name='evaluation_access_extension_id')))
       OR NOT EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema='public' AND table_name='competition_members' AND column_name='attendee_identity_id')
       OR EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema='public' AND table_name='attendance_scan_requests' AND column_name='checkpoint')
       OR (SELECT count(*) FROM information_schema.columns WHERE table_schema='public' AND table_name='participants'
           AND column_name IN ('bulk_verification_required','bulk_email_verified_at','bulk_email_token_hash'))<>3 THEN
        RAISE EXCEPTION 'Expected complete Phase 26 schema. No records inserted.';
    END IF;
    SELECT id INTO edition_id FROM public.congress_editions WHERE id=3 AND edition_number=9
        AND title='9th MIMAROPA Regional IT Congress' AND is_current AND status='published'
        AND congress_date=event_day AND capacity=1000 AND timezone='Asia/Manila';
    IF edition_id IS NULL OR event_day >= (CURRENT_TIMESTAMP AT TIME ZONE 'Asia/Manila')::date THEN
        RAISE EXCEPTION 'Target must be the exact past, empty current 9th edition.';
    END IF;
    IF EXISTS (SELECT 1 FROM public.registrations WHERE congress_edition_id=edition_id)
       OR EXISTS (SELECT 1 FROM public.competition_registrations WHERE congress_edition_id=edition_id)
       OR EXISTS (SELECT 1 FROM public.attendance_records WHERE congress_edition_id=edition_id)
       OR EXISTS (SELECT 1 FROM public.attendance_scan_requests WHERE congress_edition_id=edition_id)
       OR EXISTS (SELECT 1 FROM public.evaluation_submissions WHERE congress_edition_id=edition_id)
       OR EXISTS (SELECT 1 FROM public.certificates WHERE congress_edition_id=edition_id)
       OR EXISTS (SELECT 1 FROM public.payment_transactions WHERE congress_edition_id=edition_id)
       OR EXISTS (SELECT 1 FROM public.payment_allocations WHERE congress_edition_id=edition_id)
       OR EXISTS (SELECT 1 FROM public.competition_payment_allocations WHERE congress_edition_id=edition_id)
       OR EXISTS (SELECT 1 FROM public.registration_email_verifications WHERE congress_edition_id=edition_id)
       OR EXISTS (SELECT 1 FROM public.privacy_acknowledgments WHERE congress_edition_id=edition_id AND user_id IS NULL)
       OR EXISTS (SELECT 1 FROM public.email_messages WHERE congress_edition_id=edition_id AND recipient_type NOT IN ('personnel','invitee'))
       OR EXISTS (SELECT 1 FROM public.email_messages WHERE status IN ('pending','sending','retry_wait','uncertain'))
       OR EXISTS (SELECT 1 FROM public.jobs) THEN
        RAISE EXCEPTION 'Existing target activity or unfinished queue/email work; no seed permitted.';
    END IF;
    IF (SELECT count(*) FROM public.users WHERE account_type='super_admin' AND is_active AND email_verified_at IS NOT NULL) <> 1 THEN
        RAISE EXCEPTION 'One authorized verified administrator is required before seeding.';
    END IF;
    SELECT id INTO STRICT admin_id FROM public.users WHERE account_type='super_admin' AND is_active AND email_verified_at IS NOT NULL;
    SELECT id,version,promo_basis INTO setting_id,setting_version,promotion_basis FROM public.edition_settings
        WHERE congress_edition_id=edition_id AND status='published' AND regular_fee_centavos=fee
        AND public_individual_enabled AND public_bulk_enabled AND public_competition_enabled AND automatic_registration
        AND minimum_bulk_size<=4 AND (maximum_bulk_size IS NULL OR maximum_bulk_size>=8)
        AND roster_max_rows>=8 AND (NOT bulk_promo_enabled OR promo_paid_slots>8);
    IF setting_id IS NULL THEN
        RAISE EXCEPTION 'Current published fee, registration controls or bulk pricing/size differ from fixture assumptions.';
    END IF;
    SELECT cv.competition_id,cv.id INTO contest_id,version_id FROM public.competition_versions cv
        JOIN public.competitions co ON co.id=cv.competition_id AND co.congress_edition_id=cv.congress_edition_id
        WHERE co.id=1 AND co.congress_edition_id=edition_id AND co.is_active AND cv.status='published'
        AND cv.title='Regional IT Quiz Bowl' AND cv.format='team' AND cv.min_members=3 AND cv.max_members=3
        AND cv.coach_mode='separate' AND cv.coach_required AND cv.fee_centavos=fee AND cv.fee_basis='per_entry';
    IF contest_id IS NULL OR (SELECT count(*) FROM public.competitions co JOIN public.competition_versions cv
        ON cv.competition_id=co.id WHERE co.congress_edition_id=edition_id AND co.is_active AND cv.status='published')<>1 THEN
        RAISE EXCEPTION 'Published competition configuration changed.';
    END IF;
    event_at := (event_day::timestamp + interval '8 hours') AT TIME ZONE 'Asia/Manila';
    INSERT INTO public.registration_counters(kind,last_number,created_at,updated_at)
        VALUES('individual',0,now(),now()),('bulk',0,now(),now()),('competition',0,now(),now())
        ON CONFLICT(kind) DO NOTHING;
    SELECT last_number INTO STRICT ind_base FROM public.registration_counters WHERE kind='individual';
    SELECT last_number INTO STRICT bulk_base FROM public.registration_counters WHERE kind='bulk';
    SELECT last_number INTO STRICT comp_base FROM public.registration_counters WHERE kind='competition';
    IF ind_base>999947 OR bulk_base>999979 OR comp_base>999991 THEN
        RAISE EXCEPTION 'Reference counter exceeds fixture range.';
    END IF;
    UPDATE public.congress_editions SET title=title||' (Demonstration)',
        description=concat_ws(E'\n\n',nullif(description,''),'Fictional demonstration records only. No actual enrollment, attendance or payment is represented.'),
        updated_at=now() WHERE id=edition_id;
    FOR school IN SELECT * FROM (VALUES
        (1,'Divine Word College of Calapan, Inc.','DWCC','college','Oriental Mindoro','Calapan City'),
        (2,'Mindoro State University','MinSU','university','Oriental Mindoro','Victoria'),
        (3,'Occidental Mindoro State University','OMSU','university','Occidental Mindoro','San Jose'),
        (4,'Divine Word College of San Jose','DWCSJ','college','Occidental Mindoro','San Jose'),
        (5,'Oriental Mindoro National High School','OMNHS','school','Oriental Mindoro','Calapan City'),
        (6,'Canubing National High School','CNHS','school','Oriental Mindoro','Calapan City'),
        (7,'San Jose National High School','SJNHS','school','Occidental Mindoro','San Jose'),
        (8,'Labasan National High School','LNHS','school','Oriental Mindoro','Bongabong')
    ) AS x(idx,name,abbr,kind,province,city) ORDER BY idx LOOP
        SELECT id INTO school_id FROM public.institutions WHERE lower(btrim(name))=lower(school.name);
        IF (SELECT count(*) FROM public.institutions WHERE lower(btrim(name))=lower(school.name))>1 THEN
            RAISE EXCEPTION 'Ambiguous institution directory entry.';
        END IF;
        IF school_id IS NULL THEN
            INSERT INTO public.institutions(name,abbreviation,type,province,city_municipality,region,is_active,created_at,updated_at)
                VALUES(school.name,school.abbr,school.kind,school.province,school.city,'MIMAROPA',true,now(),now())
                RETURNING id INTO school_id;
        ELSIF NOT EXISTS (SELECT 1 FROM public.institutions WHERE id=school_id AND is_active) THEN
            RAISE EXCEPTION 'Existing institution is inactive.';
        END IF;
        schools := array_append(schools,school_id);
    END LOOP;
    n:=0;
    FOR r IN 1..expected_reg LOOP
        reg_kind:=CASE WHEN r <= 52 THEN 'individual' ELSE 'bulk' END;
        slots:=CASE WHEN reg_kind='individual' THEN 1 ELSE 4+(r%5) END;
        faculty_count:=CASE WHEN reg_kind='bulk' THEN 1 WHEN r%5=0 THEN 1 ELSE 0 END;
        school_index:=1+((r*5+r/7)%8);
        school_id:=schools[school_index];
        SELECT name,coalesce(nullif(concat_ws(', ',city_municipality,province),''),'Mindoro, MIMAROPA'),school_index>=5 INTO STRICT school_name,school_address,school_is_high FROM public.institutions WHERE id=school_id;
        state:=CASE r%10 WHEN 0 THEN 'rejected' WHEN 1 THEN 'pending' WHEN 2 THEN 'on_hold' WHEN 3 THEN 'pending' ELSE 'approved' END;
        submitted:=event_at - ((14+r%28)||' days')::interval + ((r%12)||' hours')::interval;
        reviewed:=submitted + interval '1 day';
        reg_ref:=CASE WHEN reg_kind='individual' THEN 'ATT-IND-' ELSE 'ATT-BLK-' END||lpad((CASE WHEN reg_kind='individual' THEN ind_base+r ELSE bulk_base+r-52 END)::text,6,'0');
        contact:=first_names[1+(n%24)]||' '||surnames[1+((n/24+n%7)%24)];
        contact_mail:='registrant.'||lpad(r::text,3,'0')||'@example.invalid';
        phone:='09'||lpad((123456789+r*7937)::text,9,'0');
        INSERT INTO public.registrations(public_id,reference_code,congress_edition_id,edition_setting_id,institution_id,institution_name_snapshot,institution_address_snapshot,
            kind,source,status,contact_name,contact_email,contact_number,additional_fields,representative_is_authorized,participant_count,paid_slots,free_slots,
            faculty_count_mode,declared_faculty_count,currency,unit_fee_centavos,gross_centavos,discount_centavos,amount_due_centavos,pricing_snapshot,
            submitted_at,reviewed_by,reviewed_at,review_reason,approved_at,created_at,updated_at)
        VALUES(gen_random_uuid(),reg_ref,edition_id,setting_id,school_id,school_name,school_address,reg_kind,'public',state,contact,contact_mail,phone,
            '{"demonstration":true}'::jsonb,reg_kind='bulk',slots,slots,0,'member_roles',faculty_count,'PHP',fee,slots*fee,0,slots*fee,
            jsonb_build_object('setting_id',setting_id,'version',setting_version,'early_bird',false,'fee_centavos',fee,'free_slots',0,'promotion_basis',promotion_basis,'demonstration',true),
            submitted,CASE WHEN state IN ('approved','on_hold','rejected') THEN admin_id END,
            CASE WHEN state IN ('approved','on_hold','rejected') THEN reviewed END,
            CASE state WHEN 'rejected' THEN 'Payment reference could not be verified.' WHEN 'on_hold' THEN 'Waiting for payment clarification.' END,
            CASE WHEN state='approved' THEN reviewed END,submitted,reviewed)
        RETURNING id INTO reg_id;
        FOR j IN 1..slots LOOP
            fullname:=first_names[1+(n%24)]||' '||surnames[1+((n/24+n%7)%24)];
            n:=n+1;
            role_name:=CASE WHEN j<=faculty_count THEN 'faculty' ELSE 'student' END;
            person_mail:=CASE WHEN j=1 AND reg_kind='individual' THEN contact_mail ELSE 'attendee.'||lpad(n::text,3,'0')||'@example.invalid' END;
            INSERT INTO public.participants(public_id,participant_code,registration_id,slot_number,occupant_version,full_name,normalized_name,email,contact_number,
                role,education_level,program,year_level,fee_class,slot_fee_centavos,status,created_at,updated_at)
            VALUES(gen_random_uuid(),reg_ref||'-'||lpad(j::text,2,'0'),reg_id,j,1,fullname,lower(fullname),person_mail,CASE WHEN person_mail=contact_mail THEN phone ELSE '09'||lpad((345678901+n*7937)::text,9,'0') END,
                role_name,CASE WHEN role_name='student' THEN CASE WHEN school_is_high THEN 'senior_high' ELSE 'undergraduate' END END,
                CASE WHEN role_name='student' THEN CASE WHEN school_is_high THEN (ARRAY['STEM','ICT'])[1+(n%2)] ELSE (ARRAY['BS Information Technology','BS Computer Science','BS Information Systems'])[1+(n%3)] END END,
                CASE WHEN role_name='student' THEN CASE WHEN school_is_high THEN (ARRAY['Grade 11','Grade 12'])[1+(n%2)] ELSE (ARRAY['1st Year','2nd Year','3rd Year','4th Year'])[1+(n%4)] END END,
                'paid',fee,'active',submitted,reviewed)
            RETURNING id INTO person_id;
            IF state='approved' AND n%7<>0 THEN
                present_at:=event_at + ((n%55)||' minutes')::interval;
                INSERT INTO public.attendance_scan_requests(request_id,congress_edition_id,actor_user_id,operation,request_fingerprint,result,created_at,completed_at)
                VALUES(gen_random_uuid(),edition_id,admin_id,'manual_check_in',repeat(md5('demo-entry-'||n),2),'success',present_at,present_at)
                RETURNING id INTO scan_id;
                INSERT INTO public.attendance_records(public_id,congress_edition_id,registration_id,participant_id,occupant_version,scan_request_id,source,recorded_by,checked_in_at,recorded_at,reason)
                VALUES(gen_random_uuid(),edition_id,reg_id,person_id,1,scan_id,'manual',admin_id,present_at,present_at,'Fictional demonstration check-in.');
            END IF;
        END LOOP;
        expected_people:=expected_people+slots;
        IF state='approved' THEN
            INSERT INTO public.payment_transactions(public_id,congress_edition_id,edition_payment_method_id,provider_name,account_fingerprint,verified_reference,normalized_reference,currency,
                verified_amount_centavos,paid_at,verified_by,verified_at,verification_notes,evidence_references,status,created_at,updated_at)
            VALUES(gen_random_uuid(),edition_id,NULL,'Congress registration counter (demonstration)',repeat(md5('isolated-demonstration-account'),2),
                'D-'||reg_ref,lower('D-'||reg_ref),'PHP',slots*fee,submitted,admin_id,reviewed,'Fictional demonstration transaction. No money received.',NULL,'verified',reviewed,reviewed)
            RETURNING id INTO transaction_id;
            INSERT INTO public.payment_allocations(payment_transaction_id,registration_id,congress_edition_id,amount_centavos,allocated_by,allocated_at,created_at,updated_at)
            VALUES(transaction_id,reg_id,edition_id,slots*fee,admin_id,reviewed,reviewed,reviewed);
        END IF;
    END LOOP;
    UPDATE public.registration_counters SET last_number=ind_base+52,updated_at=now() WHERE kind='individual';
    UPDATE public.registration_counters SET last_number=bulk_base+20,updated_at=now() WHERE kind='bulk';
    n:=0;
    member_count:=3;
        FOR school_index IN 1..8 LOOP
            school_id:=schools[school_index];
            IF (SELECT count(*) FROM public.participants p JOIN public.registrations x ON x.id=p.registration_id
                WHERE x.congress_edition_id=edition_id AND x.institution_id=school_id AND x.status='approved' AND p.status='active' AND p.role='student') < member_count THEN
                RAISE EXCEPTION 'Insufficient approved contestants for demonstration school.';
            END IF;
            SELECT x.institution_name_snapshot,p.full_name,p.email,p.contact_number INTO STRICT picked
            FROM public.participants p JOIN public.registrations x ON x.id=p.registration_id
            WHERE x.congress_edition_id=edition_id AND x.institution_id=school_id AND x.status='approved' AND p.role='student' AND p.status='active' ORDER BY p.id LIMIT 1;
            n:=n+1;
            state:=CASE school_index WHEN 6 THEN 'pending' WHEN 7 THEN 'on_hold' WHEN 8 THEN 'rejected' ELSE 'approved' END;
            submitted:=event_at-interval '7 days'; reviewed:=submitted+interval '1 day';
            INSERT INTO public.competition_registrations(public_id,reference_code,competition_id,competition_version_id,congress_edition_id,edition_setting_id,
                institution_id,institution_name_snapshot,team_name,contact_name,contact_email,contact_number,additional_fields,currency,amount_due_centavos,pricing_snapshot,
                source,status,submitted_at,reviewed_by,reviewed_at,review_reason,approved_at,created_at,updated_at)
            VALUES(gen_random_uuid(),'ATT-COM-'||lpad((comp_base+n)::text,6,'0'),contest_id,version_id,edition_id,setting_id,school_id,picked.institution_name_snapshot,
                (ARRAY['Byte Builders','Pixel Pioneers','Syntax Squad','Digital Navigators','Logic Legends','Code Crafters','Tech Trailblazers','Circuit Minds'])[school_index],
                picked.full_name,picked.email,picked.contact_number,'{"demonstration":true}'::jsonb,'PHP',fee,
                jsonb_build_object('fee_centavos',fee,'fee_basis','per_entry','contestant_count',member_count,'demonstration',true),
                'public',state,submitted,CASE WHEN state<>'pending' THEN admin_id END,CASE WHEN state<>'pending' THEN reviewed END,
                CASE state WHEN 'rejected' THEN 'Roster documentation incomplete.' WHEN 'on_hold' THEN 'Awaiting roster clarification.' END,
                CASE WHEN state='approved' THEN reviewed END,submitted,reviewed)
            RETURNING id INTO entry_id;
            position_no:=0;
            FOR member IN SELECT p.id,p.registration_id,p.full_name,p.occupant_version FROM public.participants p JOIN public.registrations x ON x.id=p.registration_id
                WHERE x.congress_edition_id=edition_id AND x.institution_id=school_id AND x.status='approved' AND p.role='student' AND p.status='active'
                ORDER BY p.id LIMIT member_count LOOP
                position_no:=position_no+1;
                INSERT INTO public.competition_members(competition_registration_id,congress_edition_id,participant_id,registration_id,occupant_version,
                    full_name_snapshot,member_role,position,added_at,created_at,updated_at)
                VALUES(entry_id,edition_id,member.id,member.registration_id,member.occupant_version,member.full_name,'contestant',position_no,submitted,submitted,reviewed);
            END LOOP;
            SELECT p.id,p.registration_id,p.full_name,p.occupant_version INTO STRICT member
                FROM public.participants p JOIN public.registrations x ON x.id=p.registration_id
                WHERE x.congress_edition_id=edition_id AND x.institution_id=school_id AND x.status='approved' AND p.role='faculty' AND p.status='active'
                ORDER BY p.id LIMIT 1;
            INSERT INTO public.competition_members(competition_registration_id,congress_edition_id,participant_id,registration_id,occupant_version,
                full_name_snapshot,member_role,position,added_at,created_at,updated_at)
                VALUES(entry_id,edition_id,member.id,member.registration_id,member.occupant_version,member.full_name,'coach',1,submitted,submitted,reviewed);
            IF state='approved' THEN
                reg_ref:='ATT-COM-'||lpad((comp_base+n)::text,6,'0');
                INSERT INTO public.payment_transactions(public_id,congress_edition_id,edition_payment_method_id,provider_name,account_fingerprint,verified_reference,normalized_reference,currency,
                    verified_amount_centavos,paid_at,verified_by,verified_at,verification_notes,evidence_references,status,created_at,updated_at)
                VALUES(gen_random_uuid(),edition_id,NULL,'Congress registration counter (demonstration)',repeat(md5('isolated-demonstration-account'),2),
                    'D-'||reg_ref,lower('D-'||reg_ref),'PHP',fee,submitted,admin_id,reviewed,'Fictional demonstration transaction. No money received.',NULL,'verified',reviewed,reviewed)
                RETURNING id INTO transaction_id;
                INSERT INTO public.competition_payment_allocations(payment_transaction_id,competition_registration_id,congress_edition_id,amount_centavos,allocated_by,allocated_at,created_at,updated_at)
                VALUES(transaction_id,entry_id,edition_id,fee,admin_id,reviewed,reviewed,reviewed);
            END IF;
        END LOOP;
    UPDATE public.registration_counters SET last_number=comp_base+n,updated_at=now() WHERE kind='competition';
    SELECT count(*) INTO actual_reg FROM public.registrations WHERE congress_edition_id=edition_id;
    SELECT count(*) INTO actual_approved FROM public.participants p JOIN public.registrations x ON x.id=p.registration_id WHERE x.congress_edition_id=edition_id AND x.status='approved' AND p.status='active';
    SELECT count(*) INTO actual_present FROM public.attendance_records WHERE congress_edition_id=edition_id;
    SELECT count(*) INTO actual_entries FROM public.competition_registrations WHERE congress_edition_id=edition_id;
    SELECT count(*) INTO actual_members FROM public.competition_members WHERE congress_edition_id=edition_id;
    SELECT coalesce(sum(amount_centavos),0) INTO actual_money FROM public.payment_allocations WHERE congress_edition_id=edition_id;
    IF actual_reg<>72 OR expected_people<>172
        OR (SELECT count(*) FROM public.participants p JOIN public.registrations x ON x.id=p.registration_id WHERE x.congress_edition_id=edition_id)<>172
        OR actual_approved<>106 OR actual_present<>91 OR actual_entries<>8 OR actual_members<>32
        OR actual_money<>5300000
        OR (SELECT coalesce(sum(amount_centavos),0) FROM public.competition_payment_allocations WHERE congress_edition_id=edition_id)<>250000
        OR (SELECT count(*) FROM public.attendee_identities i JOIN public.participants p ON p.id=i.participant_id
            JOIN public.registrations x ON x.id=p.registration_id WHERE x.congress_edition_id=edition_id)<>actual_approved
        OR (SELECT count(*) FROM public.competition_members m WHERE m.congress_edition_id=edition_id AND m.attendee_identity_id IS NOT NULL)<>20
        OR EXISTS(SELECT 1 FROM public.jobs)
        OR EXISTS(SELECT 1 FROM public.email_messages WHERE congress_edition_id=edition_id AND recipient_type NOT IN ('personnel','invitee'))
        OR EXISTS(SELECT 1 FROM public.registration_email_verifications WHERE congress_edition_id=edition_id) THEN
        RAISE EXCEPTION 'Demonstration count, identity, payment or mail-isolation validation failed.';
    END IF;
    INSERT INTO public.audit_logs(public_id,congress_edition_id,actor_type,module,action,subject_type,subject_id,result,metadata,reason,occurred_at)
        VALUES(gen_random_uuid(),edition_id,'system','demonstration','dashboard_seed','congress_edition',edition_id::text,'success',
            jsonb_build_object('fictional',true,'registrations',actual_reg,'participants',expected_people,'entries',actual_entries,'registration_centavos',actual_money,'competition_centavos',250000),
            'Owner-authorized disposable 9th-edition demonstration. Not actual transactions or attendance.',now());
    RAISE NOTICE 'DEMONSTRATION ONLY: % registrations, % attendees, % approved, % present, % competition entries, % competition members, % fictional registration centavos plus 250000 competition centavos.',
        actual_reg,expected_people,actual_approved,actual_present,actual_entries,actual_members,actual_money;
END;
$dashboard_seed$;
