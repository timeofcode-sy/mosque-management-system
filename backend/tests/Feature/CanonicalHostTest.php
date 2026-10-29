<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * عنوانٌ واحد للموقع: www يُحال إلى العنوان الرسمي، وما عداه يمرّ كما هو.
 */
class CanonicalHostTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'https://nuzuln.com']);
    }

    public function test_www_is_permanently_redirected_to_the_canonical_host_keeping_the_path_and_query(): void
    {
        $this->get('https://www.nuzuln.com/about?utm_source=whatsapp')
            ->assertStatus(301)
            ->assertRedirect('https://nuzuln.com/about?utm_source=whatsapp');

        $this->get('https://www.nuzuln.com/')->assertStatus(301)->assertRedirect('https://nuzuln.com/');
    }

    public function test_the_canonical_host_and_other_hosts_are_served_as_they_are(): void
    {
        $this->get('https://nuzuln.com/about')->assertOk();
        $this->get('https://demo.nuzuln.com/about')->assertOk();
    }

    public function test_a_form_posted_to_www_is_not_redirected(): void
    {
        $this->post('https://www.nuzuln.com/contact', [])->assertStatus(302)->assertSessionHasErrors('name');
    }
}
