<?php

namespace Tests\Unit;

use App\Http\Controllers\Society\AppInviteController;
use App\Support\AppDownload;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * 13-12-2026: ELT Society app download QR card + e-mail invite. No database, no real e-mail (array mailer).
 * Run: php vendor/bin/phpunit tests/Unit/AppInviteTest.php
 */
class AppInviteTest extends TestCase
{
    public function test_member_email_field_is_split_cleaned_and_deduplicated(): void
    {
        $this->assertSame([], AppDownload::emailsOf(null));
        $this->assertSame([], AppDownload::emailsOf(''));
        $this->assertSame([], AppDownload::emailsOf('na'));
        $this->assertSame([], AppDownload::emailsOf('rahul@'));
        $this->assertSame(['rahul@gmail.com'], AppDownload::emailsOf(' Rahul@Gmail.com '));
        $this->assertSame(['a@x.com', 'b@y.in'], AppDownload::emailsOf('a@x.com, b@y.in; A@X.com'));
        $this->assertSame(['a@x.com', 'b@y.in'], AppDownload::emailsOf('a@x.com / b@y.in'));
        $this->assertSame(['a@x.com'], AppDownload::emailsOf('<a@x.com>'));
        $this->assertCount(3, AppDownload::emailsOf('a@x.com b@x.com c@x.com d@x.com'));
    }

    public function test_qr_files_exist_and_point_to_the_download_page(): void
    {
        $svg = (string) file_get_contents(public_path('images/elt-app-qr.svg'));
        $this->assertStringContainsString('<svg', $svg);
        $this->assertStringContainsString('viewBox="0 0 41 41"', $svg);
        $png = getimagesize(public_path('images/elt-app-qr.png'));
        $this->assertSame([656, 656], [$png[0], $png[1]]);
        $info = AppDownload::info();
        $this->assertStringEndsWith('/download-app', $info['pageUrl']);
        $this->assertStringEndsWith('/download-app/apk', $info['apkUrl']);
        $this->assertIsBool($info['ready']);
    }

    public function test_app_file_is_found_in_storage_or_public_downloads_and_served(): void
    {
        $pub = public_path('downloads/' . AppDownload::MAIN);
        $up = storage_path('app/downloads/' . AppDownload::MAIN);
        $made = [];
        if (!is_file($up) && !is_file($pub)) {
            @mkdir(dirname($pub), 0775, true);
            file_put_contents($pub, "PK\x03\x04 test apk");
            $made[] = $pub;
        }
        try {
            $this->assertSame(is_file($up) ? $up : $pub, AppDownload::path());
            $this->assertTrue(AppDownload::info()['ready']);
            $res = (new \App\Http\Controllers\AppDownloadController())->apk();
            $this->assertInstanceOf(\Symfony\Component\HttpFoundation\BinaryFileResponse::class, $res);
            $this->assertSame('application/vnd.android.package-archive', $res->headers->get('Content-Type'));
            $this->assertStringContainsString('ELT-Society.apk', (string) $res->headers->get('Content-Disposition'));
            $card = view('partials.app-qr-card')->render();
            $this->assertStringContainsString('/download-app/apk', $card, 'with the file present the button downloads it');
        } finally {
            foreach ($made as $f) {
                @unlink($f);
            }
        }
    }

    public function test_routes_are_registered(): void
    {
        foreach (['app.download', 'app.download.apk', 'society.memberApp.appInvite', 'society.memberApp.appInvite.preview', 'society.memberApp.appInvite.send'] as $r) {
            $this->assertTrue(Route::has($r), $r);
        }
        $this->assertStringEndsWith('/society/member-app/app-invite', route('society.memberApp.appInvite', [], false));
    }

    public function test_qr_card_renders_full_and_compact(): void
    {
        $full = view('partials.app-qr-card', ['aqHeading' => 'h1'])->render();
        $this->assertStringContainsString('images/elt-app-qr.svg', $full);
        $this->assertStringContainsString('Download for Android', $full);
        $this->assertStringContainsString('Scan with phone camera', $full);
        $this->assertStringContainsString('<h1 class="aq-title"', $full);
        $this->assertStringNotContainsString('E-mail the app link', $full);
        $this->assertStringContainsString('.aq-card{', $full, 'styles are included');

        $c = view('partials.app-qr-card', ['aqCompact' => true, 'aqHeading' => 'h3', 'aqInvite' => '/society/member-app/app-invite', 'aqShare' => true])->render();
        $this->assertStringContainsString('aq aq-compact', $c);
        $this->assertStringContainsString('E-mail the app link to members', $c);
        $this->assertStringContainsString('https://wa.me/?text=', $c);
    }

    public function test_download_page_renders(): void
    {
        $html = view('app-download', ['app' => AppDownload::info()])->render();
        $this->assertStringContainsString('How to install', $html);
        $this->assertStringContainsString('aq-qr', $html);
    }

    public function test_email_preview_renders_with_member_and_society(): void
    {
        $data = (new AppInviteController())->mailData('Mr. Rahul Sharma', 'B-204', 'Sunshine Heights CHS') + ['preview' => true];
        $html = view('emails.app-invite', $data)->render();
        $this->assertStringContainsString('Dear Rahul Sharma, (Flat B-204)', $html);
        $this->assertStringContainsString('Sunshine Heights CHS', $html);
        $this->assertStringContainsString('/download-app', $html);
        $this->assertStringContainsString('images/elt-app-qr.png', $html, 'preview shows the QR from the website');
        $this->assertStringContainsString('Install in 3 easy steps', $html);
    }

    public function test_real_email_embeds_the_qr_and_has_the_subject(): void
    {
        config(['mail.default' => 'array', 'mail.from.address' => 'noreply@example.com', 'mail.from.name' => 'ELT']);
        $data = (new AppInviteController())->mailData('Priya', '101', 'Sunshine Heights CHS');
        Mail::send('emails.app-invite', $data, fn ($m) => $m->to('priya@example.com', 'Priya')->subject('Sunshine Heights CHS: download the ELT Society app'));

        $msgs = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages();
        $this->assertCount(1, $msgs);
        $email = $msgs[0]->getOriginalMessage();
        $this->assertSame('Sunshine Heights CHS: download the ELT Society app', $email->getSubject());
        $this->assertSame('priya@example.com', $email->getTo()[0]->getAddress());
        $html = (string) $email->getHtmlBody();
        $this->assertStringContainsString('src="cid:', $html, 'QR image is embedded, not loaded from the web');
        $this->assertCount(1, $email->getAttachments());
        $this->assertStringContainsString('Dear Priya, (Flat 101)', $html);
    }
}
