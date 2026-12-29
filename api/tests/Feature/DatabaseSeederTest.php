<?php

namespace Tests\Feature;

use App\Actions\Job\TranslateAction;
use App\Models\JobImport;
use App\Models\JobPosting;
use App\Models\JobPostingLocation;
use App\Services\TranslatorInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeded_data_leaves_translatable_jobs(): void
    {
        $this->seed();

        $this->assertSame(20, JobImport::count());
        $this->assertSame(15, JobPosting::count());
        $this->assertSame(20, JobPostingLocation::count());

        $this->mock(TranslatorInterface::class)->shouldReceive('translate')->andReturn(['title' => '題名', 'description' => '本文']);

        $this->assertSame(5, $this->app->make(TranslateAction::class)(10)['translated']);
    }
}
