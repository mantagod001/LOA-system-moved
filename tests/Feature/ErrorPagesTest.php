<?php

namespace Tests\Feature;

use Tests\TestCase;

class ErrorPagesTest extends TestCase
{
    public function test_can_preview_custom_error_pages_in_local(): void
    {
        $this->get('/preview-error/403')
            ->assertStatus(403)
            ->assertSee('Access Restricted')
            ->assertSee('You do not have permission');

        $this->get('/preview-error/404')
            ->assertStatus(404)
            ->assertSee('Page Not Found');

        $this->get('/preview-error/419')
            ->assertStatus(419)
            ->assertSee('Session Expired');

        $this->get('/preview-error/500')
            ->assertStatus(500)
            ->assertSee('Something Went Wrong');
    }

    public function test_invalid_error_code_returns_404(): void
    {
        $this->get('/preview-error/999')
            ->assertStatus(404);
    }
}
