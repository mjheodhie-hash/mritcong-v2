<?php
return ['enabled' => env('APP_ENV') === 'production' ? (filled(env('MRITCONG_MAIL_NOT_BEFORE')) && filled(env('RESEND_API_KEY'))) : env('MRITCONG_DELIVERY_ENABLED', false)];
