{{--
    نسخةُ العرض تُعلن نفسَها في كل شاشة: من يراها يعرف أن الأسماء وهمية، وأن ما يجرّبه يُمحى الليلة.
--}}
@if (\App\Support\Demo::enabled())
    <div role="status" class="-mx-4 -mt-4 mb-4 flex items-center justify-center gap-2 border-b border-line bg-info-soft px-4 py-2 text-center text-sm font-medium text-info sm:-mx-6 sm:-mt-6 lg:-mx-8 lg:-mt-8" data-test="demo-banner">
        <flux:icon icon="information-circle" variant="micro" />
        <span>نسخة تجريبية ببيانات وهمية — جرّب ما شئت، فهي تعود إلى حالتها الأولى كل ليلة.</span>
    </div>
@endif
