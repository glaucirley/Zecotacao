<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (app()->environment('production') || config('app.env') === 'production') {
            URL::forceScheme('https');
        }

        // Auto-reparo de integridade: garantir que cotacao_itens.produto_id seja NULL para itens não encontrados
        try {
            if (!\Illuminate\Support\Facades\Cache::has('schema_cotacao_itens_produto_id_nullable')) {
                $col = \Illuminate\Support\Facades\DB::selectOne("
                    SELECT IS_NULLABLE 
                    FROM INFORMATION_SCHEMA.COLUMNS 
                    WHERE TABLE_SCHEMA = DATABASE() 
                      AND TABLE_NAME = 'cotacao_itens' 
                      AND COLUMN_NAME = 'produto_id'
                ");
                if ($col && strtoupper((string)$col->IS_NULLABLE) === 'NO') {
                    \Illuminate\Support\Facades\DB::statement('SET FOREIGN_KEY_CHECKS=0');
                    \Illuminate\Support\Facades\DB::statement('ALTER TABLE cotacao_itens MODIFY COLUMN produto_id BIGINT UNSIGNED NULL');
                    \Illuminate\Support\Facades\DB::statement('SET FOREIGN_KEY_CHECKS=1');
                }
                \Illuminate\Support\Facades\Cache::put('schema_cotacao_itens_produto_id_nullable', true, now()->addDays(7));
            }
        } catch (\Throwable $th) {}

        // Auto-reparo de integridade: garantir colunas essenciais na tabela parceiros
        try {
            if (!\Illuminate\Support\Facades\Cache::has('schema_parceiros_auto_repaired_v2')) {
                if (\Illuminate\Support\Facades\Schema::hasTable('parceiros')) {
                    \Illuminate\Support\Facades\Schema::table('parceiros', function (\Illuminate\Database\Schema\Blueprint $table) {
                        if (!\Illuminate\Support\Facades\Schema::hasColumn('parceiros', 'carteira_livre')) {
                            $table->boolean('carteira_livre')->default(false)->index();
                        }
                        if (!\Illuminate\Support\Facades\Schema::hasColumn('parceiros', 'codigo_tabela_preco')) {
                            $table->string('codigo_tabela_preco', 50)->nullable()->index();
                        }
                        if (!\Illuminate\Support\Facades\Schema::hasColumn('parceiros', 'codigo_regiao')) {
                            $table->string('codigo_regiao', 50)->nullable();
                        }
                        if (!\Illuminate\Support\Facades\Schema::hasColumn('parceiros', 'vendedor_1_codigo')) {
                            $table->string('vendedor_1_codigo', 50)->nullable()->index();
                        }
                        if (!\Illuminate\Support\Facades\Schema::hasColumn('parceiros', 'vendedor_2_codigo')) {
                            $table->string('vendedor_2_codigo', 50)->nullable()->index();
                        }
                        if (!\Illuminate\Support\Facades\Schema::hasColumn('parceiros', 'vendedor_3_codigo')) {
                            $table->string('vendedor_3_codigo', 50)->nullable()->index();
                        }
                        if (!\Illuminate\Support\Facades\Schema::hasColumn('parceiros', 'vendedor_4_codigo')) {
                            $table->string('vendedor_4_codigo', 50)->nullable()->index();
                        }
                        if (!\Illuminate\Support\Facades\Schema::hasColumn('parceiros', 'vendedor_5_codigo')) {
                            $table->string('vendedor_5_codigo', 50)->nullable()->index();
                        }
                        if (!\Illuminate\Support\Facades\Schema::hasColumn('parceiros', 'vendedor_6_codigo')) {
                            $table->string('vendedor_6_codigo', 50)->nullable()->index();
                        }
                        if (!\Illuminate\Support\Facades\Schema::hasColumn('parceiros', 'logradouro')) {
                            $table->string('logradouro', 255)->nullable();
                        }
                        if (!\Illuminate\Support\Facades\Schema::hasColumn('parceiros', 'numero')) {
                            $table->string('numero', 50)->nullable();
                        }
                        if (!\Illuminate\Support\Facades\Schema::hasColumn('parceiros', 'bairro')) {
                            $table->string('bairro', 100)->nullable();
                        }
                    });
                }
                \Illuminate\Support\Facades\Cache::put('schema_parceiros_auto_repaired_v2', true, now()->addDays(7));
            }
        } catch (\Throwable $th) {
            \Illuminate\Support\Facades\Log::warning("Auto-repair parceiros table columns failed: " . $th->getMessage());
        }

        // Rate limiter for authentication endpoints (prevent brute-force attacks)
        RateLimiter::for('login', function (Request $request) {
            $email = (string) $request->input('email');
            return Limit::perMinute(5)->by($email . '|' . $request->ip())->response(function () {
                if (request()->is('api/*') || request()->expectsJson() || request()->wantsJson() || request()->ajax()) {
                    return response()->json([
                        'success' => false,
                        'error' => 'TOO_MANY_ATTEMPTS',
                        'message' => 'Muitas tentativas de login consecutivas. Por favor, aguarde 60 segundos antes de tentar novamente.',
                    ], 429);
                }
                return back()->withErrors([
                    'email' => 'Muitas tentativas de login consecutivas. Por favor, aguarde 60 segundos antes de tentar novamente.'
                ])->withInput(request()->except('password'));
            });
        });
    }
}
