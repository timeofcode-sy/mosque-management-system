<?php

use App\Concerns\InteractsWithInstitute;
use App\Models\Announcement;
use App\Queries\AnnouncementQuery;
use Flux\Flux;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * إعلاناتُ المعهد للقراءة: الطالبُ ووليُّ الأمر والأستاذُ يقرأ كلٌّ ما وُجّه إليه — الترشيحُ نفسُه في التطبيق.
 */
new #[Title('الإعلانات')] class extends Component {
    use InteractsWithInstitute;

    public ?string $openUuid = null;

    public function mount(): void
    {
        $user = auth()->user();

        abort_if($user->teacher === null && $user->guardian === null && $user->student === null, 404);
    }

    /**
     * @return Collection<int, Announcement>
     */
    #[Computed]
    public function announcements(): Collection
    {
        $user = auth()->user();
        $query = app(AnnouncementQuery::class);

        return collect()
            ->merge($user->teacher ? $query->forTeacher($user->teacher) : [])
            ->merge($user->guardian ? $query->forGuardian($user->guardian) : [])
            ->merge($user->student ? $query->forStudent($user->student) : [])
            ->unique('id')
            ->sortByDesc('published_at')
            ->values();
    }

    #[Computed]
    public function opened(): ?Announcement
    {
        return $this->announcements->firstWhere('uuid', $this->openUuid);
    }

    public function open(string $uuid): void
    {
        $this->openUuid = $uuid;

        Flux::modal('announcement')->show();
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <x-page-header heading="الإعلانات" :subheading="$this->institute?->name" />

    @if ($this->announcements->isEmpty())
        <flux:text class="rounded-xl border border-line bg-raised p-6 text-center">لا إعلانات الآن.</flux:text>
    @else
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($this->announcements as $announcement)
                <button type="button" class="flex text-start" wire:key="announcement-{{ $announcement->id }}" wire:click="open('{{ $announcement->uuid }}')">
                    <x-announcement-card :announcement="$announcement" class="w-full" />
                </button>
            @endforeach
        </div>
    @endif

    <flux:modal name="announcement" class="w-full max-w-xl">
        @if ($this->opened)
            <article class="space-y-4">
                <flux:heading size="lg">{{ $this->opened->title }}</flux:heading>
                @if ($this->opened->image_path)
                    <img src="{{ Storage::url($this->opened->image_path) }}" alt="" class="w-full rounded-lg" />
                @endif
                <p class="whitespace-pre-line leading-relaxed">{{ $this->opened->body }}</p>
                <flux:text size="sm" class="latin-numerals">{{ $this->opened->published_at?->format('Y-m-d') }}</flux:text>
            </article>
        @endif
    </flux:modal>
</div>
