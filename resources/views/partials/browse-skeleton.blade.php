{{-- Placeholder results while a search runs. $layout is cards or list; shapes follow browse-cards / browse-hit. --}}
@if ($layout === 'cards')
    <ul class="mb-bgrid mb-skel" aria-hidden="true">
        @for ($i = 0; $i < 6; $i++)
            <li class="mb-bcard">
                <div class="mb-row" style="gap:14px;flex-wrap:nowrap">
                    <div class="mb-sk" style="width:56px;height:56px;border-radius:12px;flex:none"></div>
                    <div class="mb-stack mb-grow" style="gap:8px">
                        <div class="mb-sk" style="width:60%;height:16px"></div>
                        <div class="mb-sk" style="width:35%;height:12px"></div>
                    </div>
                </div>
                <div class="mb-stack mb-grow" style="gap:8px">
                    <div class="mb-sk" style="height:12px"></div>
                    <div class="mb-sk" style="width:80%;height:12px"></div>
                </div>
                <div class="mb-row" style="gap:6px">
                    <div class="mb-sk" style="width:64px;height:20px;border-radius:999px"></div>
                    <div class="mb-sk" style="width:52px;height:20px;border-radius:999px"></div>
                </div>
                <div class="mb-row mb-between">
                    <div class="mb-sk" style="width:90px;height:12px"></div>
                    <div class="mb-sk" style="width:96px;height:32px;border-radius:8px"></div>
                </div>
            </li>
        @endfor
    </ul>
@else
    <ul class="mb-list mb-skel" aria-hidden="true">
        @for ($i = 0; $i < 6; $i++)
            <li class="mb-result">
                <div class="mb-sk" style="width:56px;height:56px;border-radius:12px;flex:none"></div>
                <div class="mb-stack mb-grow" style="gap:8px">
                    <div class="mb-sk" style="width:40%;height:16px"></div>
                    <div class="mb-sk" style="width:85%;height:12px"></div>
                    <div class="mb-sk" style="width:55%;height:12px"></div>
                </div>
                <div class="mb-sk" style="width:96px;height:32px;border-radius:8px;flex:none"></div>
            </li>
        @endfor
    </ul>
@endif
