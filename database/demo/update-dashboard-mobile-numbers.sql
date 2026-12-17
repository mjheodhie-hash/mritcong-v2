-- Run only against the owner-authorized disposable demonstration.
-- These numbers are fictional-looking display data, not verified or owned phone numbers.
-- Do not call or text them. No real/historical record is selected.
-- One atomic DO statement. Repeat safely: existing non-placeholder numbers are untouched.
DO $demo_phone$
DECLARE
    changed_reg integer;
    changed_people integer;
    changed_comp integer;
BEGIN
    IF current_setting('mritcong.demo_phone_confirmation',true) IS DISTINCT FROM 'current-9th-disposable-only' THEN
        RAISE EXCEPTION 'Explicit demonstration confirmation required.';
    END IF;
    LOCK TABLE public.congress_editions, public.registrations, public.participants,
        public.competition_registrations IN SHARE ROW EXCLUSIVE MODE;
    IF NOT EXISTS (SELECT 1 FROM public.congress_editions
        WHERE id=3 AND edition_number=9 AND is_current
        AND title='9th MIMAROPA Regional IT Congress (Demonstration)')
      OR NOT EXISTS (SELECT 1 FROM public.audit_logs WHERE congress_edition_id=3
        AND module='demonstration' AND action='dashboard_seed' AND result='success'
        AND metadata::jsonb->>'fictional'='true') THEN
        RAISE EXCEPTION 'Expected previously seeded disposable 9th edition.';
    END IF;
    IF (SELECT count(*) FROM public.registrations WHERE congress_edition_id=3
        AND additional_fields::jsonb->>'demonstration'='true'
        AND contact_email ~ '^registrant\.[0-9]{3}@example\.invalid$')<>72
      OR (SELECT count(*) FROM public.participants p JOIN public.registrations r ON r.id=p.registration_id
        WHERE r.congress_edition_id=3 AND r.additional_fields::jsonb->>'demonstration'='true'
        AND r.contact_email ~ '^registrant\.[0-9]{3}@example\.invalid$'
        AND p.email ~ '^(registrant|attendee)\.[0-9]{3}@example\.invalid$')<>172
      OR (SELECT count(*) FROM public.competition_registrations WHERE congress_edition_id=3
        AND additional_fields::jsonb->>'demonstration'='true'
        AND contact_email ~ '^(registrant|attendee)\.[0-9]{3}@example\.invalid$')<>8 THEN
        RAISE EXCEPTION 'Demonstration record inventory differs; no update performed.';
    END IF;

    UPDATE public.registrations
    SET contact_number='09'||lpad((123456789+substring(contact_email from '\.([0-9]{3})@')::integer*7937)::text,9,'0'), updated_at=now()
    WHERE congress_edition_id=3 AND additional_fields::jsonb->>'demonstration'='true'
        AND contact_email ~ '^registrant\.[0-9]{3}@example\.invalid$' AND contact_number ~ '^0000000[0-9]{4}$';
    GET DIAGNOSTICS changed_reg=ROW_COUNT;

    UPDATE public.participants p
    SET contact_number='09'||lpad(((CASE WHEN p.email LIKE 'registrant.%' THEN 123456789 ELSE 345678901 END)
        +substring(p.email from '\.([0-9]{3})@')::integer*7937)::text,9,'0'), updated_at=now()
    FROM public.registrations r
    WHERE r.id=p.registration_id AND r.congress_edition_id=3
        AND r.additional_fields::jsonb->>'demonstration'='true'
        AND r.contact_email ~ '^registrant\.[0-9]{3}@example\.invalid$'
        AND p.email ~ '^(registrant|attendee)\.[0-9]{3}@example\.invalid$'
        AND p.contact_number ~ '^0000000[0-9]{4}$';
    GET DIAGNOSTICS changed_people=ROW_COUNT;

    UPDATE public.competition_registrations c
    SET contact_number='09'||lpad(((CASE WHEN c.contact_email LIKE 'registrant.%' THEN 123456789 ELSE 345678901 END)
        +substring(c.contact_email from '\.([0-9]{3})@')::integer*7937)::text,9,'0'), updated_at=now()
    WHERE c.congress_edition_id=3 AND c.additional_fields::jsonb->>'demonstration'='true'
        AND c.contact_email ~ '^(registrant|attendee)\.[0-9]{3}@example\.invalid$'
        AND c.contact_number ~ '^0000000[0-9]{4}$';
    GET DIAGNOSTICS changed_comp=ROW_COUNT;

    IF changed_reg+changed_people+changed_comp>0 THEN
        INSERT INTO public.audit_logs(public_id,congress_edition_id,actor_type,module,action,subject_type,subject_id,result,metadata,reason,occurred_at)
        VALUES(gen_random_uuid(),3,'system','demonstration','dashboard_phone_cleanup','congress_edition','3','success',
            jsonb_build_object('fictional',true,'registrations',changed_reg,'participants',changed_people,'entries',changed_comp),
            'Replace zero-only demonstration phone placeholders; no real contact verification.',now());
    END IF;
    RAISE NOTICE 'Updated demonstration phones: % registration contacts, % attendees, % competition contacts.',changed_reg,changed_people,changed_comp;
END;
$demo_phone$;
