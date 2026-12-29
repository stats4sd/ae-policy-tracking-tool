<div class="mb-0 w-full flex">
    @foreach($tabs as $id => $tab)
        <x-block-tab
                :active="$id === $activeTab"
                :title='"{$id}. {$tab}"'
                :id="$id"
            />
    @endforeach
</div>
