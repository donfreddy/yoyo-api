{{-- API reference section of the documentation: the endpoints grouped like the Postman collection. --}}
<p>Import <a href="api/RideX.postman_collection.json">the Postman collection</a> to try every endpoint. Endpoints marked <span class="badge">public</span> need no token.</p>
{{ $introduction }}
@foreach ($groups as $group)
    <h2>{{ $group['title'] }}</h2>
    @foreach ($group['endpoints'] as $endpoint)
        <div class="endpoint">
            <div class="endpoint-head">
                <span class="method method-{{ strtolower($endpoint['method']) }}">{{ $endpoint['method'] }}</span>
                <code>{{ $endpoint['path'] }}</code>
                @if ($endpoint['public'])<span class="badge">public</span>@endif
            </div>
            {{ $endpoint['html'] }}
        </div>
    @endforeach
@endforeach
