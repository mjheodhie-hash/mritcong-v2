<?php

namespace App\Services;

/** Presentation only: no recipients, credentials, sending or provider configuration. */
final class EmailPresentation
{
    private const ACTION_MARKER = '<!-- MRITCONG_ACTION -->';

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function plain(string $title, string $body): string
    {
        return self::frame('MRITCONG', '#032902', '<h2 style="margin:0 0 16px;font-size:22px;line-height:1.3">'.self::escape($title).'</h2><div style="overflow-wrap:anywhere">'.nl2br(self::escape($body)).'</div>');
    }

    /** Only sanitized/rendered HTML from the existing policy renderer may be passed as content. */
    public static function frame(string $heading, string $color, string $content, ?string $logoUrl = null): string
    {
        if (!preg_match('/\A#[a-fA-F0-9]{6}\z/D', $color)) $color = '#032902';
        $logo = $logoUrl ? '<img src="'.self::escape($logoUrl).'" alt="Congress logo" width="96" style="display:block;max-width:96px;height:auto;margin:12px auto">' : '';
        $header = $heading !== '' ? '<h1 style="margin:0;padding:18px 24px;color:#fff;background:'.$color.';font-size:20px;line-height:1.35">'.self::escape($heading).'</h1>' : '';
        return '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head><body style="margin:0;background:#f4f6f5;color:#17251e;font-family:Arial,sans-serif;line-height:1.6">'
            .'<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f4f6f5"><tr><td align="center" style="padding:16px 8px">'
            .'<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:600px;background:#fff;border:1px solid #dfe5e1;border-radius:12px"><tr><td style="padding:0">'.$logo.$header.'</td></tr><tr><td style="padding:24px;overflow-wrap:anywhere;word-break:break-word;white-space:pre-line">'.$content.self::ACTION_MARKER.'</td></tr></table>'
            .'</td></tr></table></body></html>';
    }

    /** Call only with a server-generated, already authorized password recovery URL. */
    public static function withResetAction(string $html, string $url, string $color = '#032902'): string
    {
        return self::withAction($html,$url,'Reset password',$color);
    }

    /** Only server-generated, authorized links; the label is escaped as text. */
    public static function withAction(string $html,string $url,string $label,string $color='#032902'): string
    {
        if (!preg_match('/\A#[a-fA-F0-9]{6}\z/D', $color)) $color = '#032902';
        $action = '<p style="margin:24px 0 0"><a href="'.self::escape($url).'" style="display:inline-block;background:'.$color.';color:#fff;text-decoration:none;font-weight:bold;padding:12px 20px;border-radius:6px">' . self::escape($label) . '</a></p>';
        return str_replace(self::ACTION_MARKER, $action, $html);
    }
}
