<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;
use Laravel\Sanctum\PersonalAccessToken;
use App\Application\Contracts\UserUseCaseInterface;
use App\Application\UseCases\UserUseCase;
use App\Application\Contracts\JobUseCaseInterface;
use App\Application\UseCases\JobUseCase;
use App\Domain\Repositories\UserRepositoryInterface;
use App\Infrastructure\Repositories\UserRepository;
use App\Domain\Repositories\JobRepositoryInterface;
use App\Infrastructure\Repositories\JobRepository;
use App\Application\Contracts\TranslateJobsUseCaseInterface;
use App\Application\UseCases\TranslateJobsUseCase;
use App\Domain\Repositories\TranslationRepositoryInterface;
use App\Infrastructure\Repositories\TranslationRepository;
use App\Domain\Services\TranslatorInterface;
use App\Infrastructure\Services\OpenAiTranslator;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        // UseCaseのバインド
        $this->app->bind(UserUseCaseInterface::class, UserUseCase::class);
        $this->app->bind(JobUseCaseInterface::class, JobUseCase::class);
        $this->app->bind(TranslateJobsUseCaseInterface::class, TranslateJobsUseCase::class);

        // Repositoryのバインド
        $this->app->bind(UserRepositoryInterface::class, UserRepository::class);
        $this->app->bind(JobRepositoryInterface::class, JobRepository::class);
        $this->app->bind(TranslationRepositoryInterface::class, TranslationRepository::class);

        /** 外部サービスのバインド */
        $this->app->bind(TranslatorInterface::class, OpenAiTranslator::class);
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);
    }
}
