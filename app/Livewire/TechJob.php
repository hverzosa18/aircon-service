<?php

namespace App\Livewire;

use App\Models\AddOn;
use App\Models\JobOrder;
use App\Services\JobService;
use App\Services\SignatureStore;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

class TechJob extends Component
{
    use WithFileUploads;

    #[Locked]
    public int $jobId;

    public array $newPhotos = [];

    // New on-site charge
    public ?string $addOnId = null;

    public string $extraDescription = '';

    public string $extraQuantity = '1';

    public string $extraUnitPrice = '';

    // Customer approval of on-site charges
    public string $approverName = '';

    public ?string $approvalSignature = null;

    // Completion
    public string $paymentMethod = 'cash';

    public string $amountPaid = '';

    public string $signerName = '';

    public ?string $completionSignature = null;

    public function mount(JobOrder $job): void
    {
        $this->authorizeJob($job);
        $this->jobId = $job->id;
        $this->approverName = $this->signerName = $job->customer->name;
    }

    private function authorizeJob(JobOrder $job): void
    {
        $user = Auth::user();

        abort_unless($user->isAdmin() || $job->technician_id === $user->technician?->id, 403);
    }

    #[Computed]
    public function job(): JobOrder
    {
        $job = JobOrder::with(['customer', 'technician', 'quote.lines', 'extras'])->findOrFail($this->jobId);
        $this->authorizeJob($job);

        return $job;
    }

    #[Computed]
    public function addOns()
    {
        return AddOn::where('is_active', true)->orderBy('name')->get();
    }

    private function refreshJob(): void
    {
        unset($this->job);
    }

    private function ensureOpen(): JobOrder
    {
        $job = $this->job;
        abort_if(in_array($job->status, ['completed', 'cancelled'], true), 422, 'This job is closed.');

        return $job;
    }

    public function start(JobService $jobs): void
    {
        $jobs->start($this->ensureOpen());
        $this->refreshJob();
    }

    public function toggleTask(int $index): void
    {
        $job = $this->ensureOpen();
        $checklist = $job->checklist ?? [];

        if (isset($checklist[$index])) {
            $checklist[$index]['done'] = ! ($checklist[$index]['done'] ?? false);
            $job->update(['checklist' => $checklist]);
        }

        $this->refreshJob();
    }

    public function updatedNewPhotos(): void
    {
        $this->validate(['newPhotos' => ['array', 'max:6'], 'newPhotos.*' => ['image', 'max:8192']]);

        $job = $this->ensureOpen();
        $paths = collect($this->newPhotos)->map(fn ($photo) => $photo->store('jobs', 'public'));
        $job->update(['photos' => array_values(array_merge($job->photos ?? [], $paths->all()))]);

        $this->newPhotos = [];
        $this->refreshJob();
    }

    public function updatedAddOnId(): void
    {
        if ($addOn = AddOn::find($this->addOnId)) {
            $this->extraDescription = "{$addOn->name} ({$addOn->unit_label})";
            $this->extraUnitPrice = (string) (float) $addOn->unit_price;
        }
    }

    public function addExtra(): void
    {
        $job = $this->ensureOpen();

        $data = $this->validate([
            'extraDescription' => ['required', 'string', 'max:160'],
            'extraQuantity' => ['required', 'numeric', 'min:0.01', 'max:999'],
            'extraUnitPrice' => ['required', 'numeric', 'min:0', 'max:1000000'],
        ], [], [
            'extraDescription' => 'description',
            'extraQuantity' => 'quantity',
            'extraUnitPrice' => 'price',
        ]);

        $job->extras()->create([
            'description' => $data['extraDescription'],
            'quantity' => $data['extraQuantity'],
            'unit_price' => $data['extraUnitPrice'],
            'approved' => false,
        ]);

        $this->reset('addOnId', 'extraDescription', 'extraUnitPrice');
        $this->extraQuantity = '1';
        $this->refreshJob();
    }

    public function removeExtra(int $extraId): void
    {
        $this->ensureOpen()->pendingExtras()->whereKey($extraId)->first()?->delete();
        $this->refreshJob();
    }

    public function approveExtras(JobService $jobs, SignatureStore $signatures): void
    {
        $job = $this->ensureOpen();

        if (! $job->pendingExtras()->exists()) {
            return;
        }

        $this->validate([
            'approverName' => ['required', 'string', 'max:120'],
            'approvalSignature' => ['required', 'string'],
        ], ['approvalSignature.required' => 'Ask the customer to sign to approve these charges.'], ['approverName' => 'customer name']);

        try {
            $path = $signatures->store($this->approvalSignature, "job{$job->id}-extras");
        } catch (InvalidArgumentException $e) {
            $this->addError('approvalSignature', 'The signature could not be read. Please sign again.');

            return;
        }

        $jobs->approveExtras($job, $path, $this->approverName);
        $this->approvalSignature = null;
        $this->amountPaid = ''; // re-default to the new amount due
        $this->dispatch('signature-saved', model: 'approvalSignature');
        $this->refreshJob();
    }

    public function complete(JobService $jobs, SignatureStore $signatures): void
    {
        $job = $this->ensureOpen();

        $this->validate([
            'paymentMethod' => ['required', 'in:'.implode(',', array_keys(JobOrder::PAYMENT_METHODS))],
            'amountPaid' => ['required', 'numeric', 'min:0'],
            'signerName' => ['required', 'string', 'max:120'],
            'completionSignature' => ['required', 'string'],
        ], ['completionSignature.required' => 'Ask the customer to sign to confirm the job is done.'], [
            'amountPaid' => 'amount paid',
            'signerName' => 'customer name',
        ]);

        try {
            $path = $signatures->store($this->completionSignature, "job{$job->id}-done");
        } catch (InvalidArgumentException $e) {
            $this->addError('completionSignature', 'The signature could not be read. Please sign again.');

            return;
        }

        $jobs->complete($job, $this->paymentMethod, (float) $this->amountPaid, $path, $this->signerName);
        $this->refreshJob();
    }

    public function render()
    {
        $job = $this->job;

        if ($this->amountPaid === '' && $job->status !== 'completed') {
            $this->amountPaid = (string) $job->balanceDue();
        }

        return view('livewire.tech-job', ['job' => $job]);
    }
}
