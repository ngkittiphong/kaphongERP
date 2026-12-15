<?php

namespace App\Livewire\Dashboard;

use App\Services\Dashboard\DashboardService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class ActivityStream extends Component
{
    public array $transfers = [];
    public array $stockChecks = [];
    public array $userEvents = [];

    private DashboardService $dashboard;

    public function boot(DashboardService $dashboard): void
    {
        $this->dashboard = $dashboard;
    }

    public function mount(): void
    {
        $this->loadActivity();
    }

    public function refreshActivity(): void
    {
        $this->loadActivity();
    }

    public function render()
    {
        return view('livewire.dashboard.activity-stream');
    }

    private function loadActivity(): void
    {
        $user = Auth::user()?->loadMissing('roles', 'status', 'type', 'profile');

        if (! $user) {
            $this->transfers = [];
            $this->stockChecks = [];
            $this->userEvents = [];
            return;
        }

        $data = $this->dashboard->getActivityStream($user);

        $this->transfers = $this->withRelativeTime($data['transfers'], 'updated_at');
        $this->stockChecks = $this->withRelativeTime($data['stock_checks'], 'performed_at');
        $this->userEvents = $this->withRelativeTime($data['user_events'], 'occurred_at');
    }

    private function withRelativeTime(array $items, string $field): array
    {
        return array_map(static function (array $item) use ($field): array {
            if ($item[$field] !== null) {
                $item[$field] = Carbon::createFromTimestamp($item[$field])->diffForHumans();
            }

            return $item;
        }, $items);
    }
}
