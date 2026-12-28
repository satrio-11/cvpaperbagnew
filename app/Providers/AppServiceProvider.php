<?php

namespace App\Providers;

use App\Models\Agreement;
use App\Models\InterdivisionNotification;
use App\Models\Order;
use App\Models\PurchaseOrder;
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

        Gate::define('order.design', fn (User $user, Order $order) => $user->can('sales.private')
            || ($order->type === 'custom' && (
                ($user->can('production.manage') && $user->can('order.read', $order))
                || ($user->can('production.view') && WorkOrder::whereHas('productionRequest.orderLine', fn ($q) => $q->where('order_id', $order->id))
                    ->when($user->role === 'operator', fn ($q) => $q->where('operator_id', $user->id))->exists())
            )));

        Gate::define('purchase.read', fn (User $user, PurchaseOrder $purchase) => $user->can('purchase.view')
            && ($user->can('purchase.financial') || in_array($purchase->status, PurchaseOrder::RELEASED, true)));

        Paginator::defaultView('components.pagination');
        Date::setLocale('id');

        View::composer('layouts.app', function ($view) {
            if (! auth()->check()) {
                return;
            }
            $uid = auth()->id();
            $unread = InterdivisionNotification::where('user_id', $uid)->whereNull('read_at')->count();
            $items = InterdivisionNotification::where('user_id', $uid)
                ->orderByRaw('CASE WHEN read_at IS NULL THEN 0 ELSE 1 END')
                ->latest('id')
                ->limit(15)
                ->get();
            $view->with([
                'unreadNotificationCount' => $unread,
                'headerNotifications' => $items,
            ]);
        });
    }
}
