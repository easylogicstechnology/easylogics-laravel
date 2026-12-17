<?php

namespace Tests\Unit;

use Tests\TestCase;

/** Terms, privacy and refund pages: public, linked to each other, and the addresses the ELT Society app opens. */
class LegalPagesTest extends TestCase
{
    public function test_pages_open_without_login(): void
    {
        $this->get('/terms')->assertOk()->assertSee('Online payments (TrustPe)')->assertSee('Refund &amp; Cancellation Policy', false);
        $this->get('/refund-policy')->assertOk()->assertSee('Cancelling a payment')->assertSee('TrustPe');
        $this->get('/privacy')->assertOk()->assertSee('Visitor and gate records')->assertSee('Google Firebase');
    }

    public function test_template_note_is_gone_and_footer_links_the_refund_policy(): void
    {
        foreach (['/terms', '/refund-policy', '/privacy'] as $p) {
            $html = $this->get($p)->assertDontSee('general template')->assertDontSee('@endsection')->assertSee(route('refund'), false)->getContent();
            // the date is in the blue header, the text in the page body (a broken section swallows the page)
            $this->assertStringContainsString('<p>Last updated 17 December 2026</p>', $html);
            $this->assertMatchesRegularExpression('#<div class="prose">\s*<p>.*<h2>1\. .*<footer#s', $html);
        }
    }
}
