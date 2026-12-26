<?php

namespace App\Providers;

use App\Models\Agreement;
use App\Models\Item;
use App\Models\MaterialRequirement;
use App\Models\MaterialTransfer;
use App\Models\Order;
use App\Models\OrderRevision;
use App\Models\Payment;
use App\Models\PurchaseOrder;
use App\Models\QcSubmission;
use App\Models\User;
use App\Models\WorkOrder;
use App\Support\Access;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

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
        foreach (Access::PERMISSIONS as $permission => $roles) {
            Gate::define($permission, fn (User $user) => $user->active && in_array($user->role, $roles, true));
        }

        Gate::define('order.read', function (User $user, Order $order) {
            if ($user->can('sales.view')) {
                return true;
            }
            if ($user->can('warehouse.execute')) {
                return in_array($order->status, ['confirmed', 'completed'], true);
            }

            return $user->can('production.manage') && $order->type === 'custom'
                && ($order->confirmed_at !== null || $order->allLines()->whereHas('productionRequest.workOrders')->exists());
        });

        Gate::define('work.read', fn (User $user, WorkOrder $work) => $user->can('warehouse.execute')
            || ($user->can('production.view') && ($user->role !== 'operator' || $work->operator_id === $user->id)));

        Gate::define('agreement.design', fn (User $user, Agreement $agreement) => $user->can('sales.private')
            || ($user->can('production.manage') && $user->can('order.read', $agreement->order))
            || ($user->can('production.view') && WorkOrder::where('agreement_id', $agreement->id)
                ->when($user->role === 'operator', fn ($query) => $query->where('operator_id', $user->id))->exists()));

        Gate::define('purchase.read', fn (User $user, PurchaseOrder $purchase) => $user->can('purchase.view')
            && ($user->can('purchase.financial') || in_array($purchase->status, PurchaseOrder::RELEASED, true)));

        Paginator::defaultView('components.pagination');
        Date::setLocale('id');

        View::composer('layouts.app', function ($view) {
            $user = auth()->user();
            if (! $user) {
                $view->with('priorityCount', 0);

                return;
            }

            $count = match ($user->role) {
                'sales' => Payment::where('status', 'pending')->count()
                    + Order::where('status', 'confirmed')->whereHas('pendingReceipts')->count(),
                'leader', 'assistant' => PurchaseOrder::awaitingApproval()->count()
                    + Payment::where('status', 'pending')->count(),
                'production' => OrderRevision::where('status', 'pending')->count()
                    + MaterialTransfer::where('status', 'pending')->count(),
                'operator' => WorkOrder::where('operator_id', $user->id)->where('status', '!=', 'closed')->count(),
                'qc' => QcSubmission::whereColumn('quantity', '>', 'reviewed')->count(),
                'warehouse', 'clerk' => Item::where('kind', 'material')->stockCondition('attention')->count()
                    + MaterialRequirement::awaitingIssue()->distinct()->count('work_order_id'),
                default => 0,
            };

            $view->with('priorityCount', (int) $count);
        });
    }
}
