<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ModelFactoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_model_has_a_working_factory(): void
    {
        $files = glob(app_path('Models/*.php'));
        $this->assertNotEmpty($files);

        foreach ($files as $file) {
            $model = 'App\\Models\\' . basename($file, '.php');

            $this->assertTrue($model::factory()->create()->exists, $model);
        }
    }
}
