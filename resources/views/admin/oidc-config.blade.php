@extends('layouts.app')

@section('content')
<div class="container-fluid mt-4">
    <div class="row">
        <div class="col-12">
            <h2>OIDC Single Sign-On Configuration</h2>
            
            <div class="card mt-3">
                <div class="card-header">
                    <h5>Moodle OIDC Client Setup</h5>
                </div>
                <div class="card-body">
                    <p class="text-muted small">
                        Follow these steps to configure OIDC in Moodle, then copy the values below.
                    </p>
                    
                    <ol class="mb-4">
                        <li>
                            <strong>Login to Moodle</strong> as administrator.
                        </li>
                        <li>
                            <strong>Navigate to Site administration &gt; Plugins &gt; Authentication &gt; Manage authentication.</strong>
                        </li>
                        <li>
                            <strong>Enable OIDC</strong> by clicking the gear icon and selecting "Configure".
                        </li>
                        <li>
                            <strong>Record the following values:</strong>
                        </li>
                    </ol>
                    
                    <table class="table table-striped table-sm mb-3">
                        <thead>
                            <tr>
                                <th>Setting</th>
                                <th>Value</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>Client ID</td>
                                <td><code id="moodle-client-id">(enter from Moodle)</code></td>
                            </tr>
                            <tr>
                                <td>Client Secret</td>
                                <td><code id="moodle-client-secret">(enter from Moodle)</code></td>
                            </tr>
                            <tr>
                                <td>Issuer URL</td>
                                <td><code id="moodle-issuer">(enter from Moodle)</code></td>
                            </tr>
                            <tr>
                                <td>Redirect URI</td>
                                <td><code>http://localhost:8000/oauth/moodle-login/callback</code></td>
                            </tr>
                            <tr>
                                <td>Scope</td>
                                <td><code>openid profile</code></td>
                            </tr>
                            <tr>
                                <td>Token Expiry</td>
                                <td><code>300</code> (seconds)</td>
                            </tr>
                        </tbody>
                    </table>
                    
                    <h6>Moodle Setup Notes:</h6>
                    <ul class="list-unstyled small">
                        <li>The <strong>Redirect URI</strong> must exactly match the callback route in this app.</li>
                        <li>The <strong>Issuer URL</strong> is the base URL of the Moodle OIDC provider (e.g., <code>https://moodle.test/oidc</code>).</li>
                        <li>After saving in Moodle, note the <strong>Client ID</strong> and <strong>Client Secret</strong> - they cannot be retrieved later.</li>
                    </ul>
                    
                    <div class="alert alert-info mt-3 small">
                        <strong>After configuring Moodle:</strong> Enter the values below and click "Validate Configuration" to test the connection.
                    </div>
                </div>
            </div>
            
            <!-- Configuration Form -->
            <div class="card mt-4">
                <div class="card-header">
                    <h5>Application .env Configuration</h5>
                </div>
                <div class="card-body">
                    <form method="POST" action="{{ route('admin.oidc-config.save') }}">
                        @csrf
                        
                        <div class="row mb-3">
                            <label for="issuer" class="col-sm-3 col-form-label">Issuer URL</label>
                            <div class="col-sm-9">
                                <input type="text" class="form-control @error('MOODLE_OIDC_ISSUER') is-invalid @enderror"
                                       id="issuer" name="MOODLE_OIDC_ISSUER"
                                       value="{{ old('MOODLE_OIDC_ISSUER', env('MOODLE_OIDC_ISSUER', '')) }}"
                                       placeholder="https://moodle.test/oidc">
                                @error('MOODLE_OIDC_ISSUER')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror>
                            </div>
                        </div>
                        
                        <div class="row mb-3">
                            <label for="client_id" class="col-sm-3 col-form-label">Client ID</label>
                            <div class="col-sm-9">
                                <input type="text" class="form-control @error('MOODLE_OIDC_CLIENT_ID') is-invalid @enderror"
                                       id="client_id" name="MOODLE_OIDC_CLIENT_ID"
                                       value="{{ old('MOODLE_OIDC_CLIENT_ID', env('MOODLE_OIDC_CLIENT_ID', '')) }}"
                                       placeholder="test-client-id">
                                @error('MOODLE_OIDC_CLIENT_ID')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror>
                            </div>
                        </div>
                        
                        <div class="row mb-3">
                            <label for="client_secret" class="col-sm-3 col-form-label">Client Secret</label>
                            <div class="col-sm-9">
                                <input type="text" class="form-control @error('MOODLE_OIDC_CLIENT_SECRET') is-invalid @enderror"
                                       id="client_secret" name="MOODLE_OIDC_CLIENT_SECRET"
                                       value="{{ old('MOODLE_OIDC_CLIENT_SECRET', env('MOODLE_OIDC_CLIENT_SECRET', '')) }}"
                                       placeholder="test-client-secret">
                                @error('MOODLE_OIDC_CLIENT_SECRET')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror>
                            </div>
                        </div>
                        
                        <div class="row mb-3">
                            <label for="redirect_uri" class="col-sm-3 col-form-label">Redirect URI</label>
                            <div class="col-sm-9">
                                <input type="url" class="form-control @error('MOODLE_OIDC_REDIRECT_URI') is-invalid @enderror"
                                       id="redirect_uri" name="MOODLE_OIDC_REDIRECT_URI"
                                       value="{{ old('MOODLE_OIDC_REDIRECT_URI', url('/oauth/moodle-login/callback')) }}"
                                       placeholder="http://localhost:8000/oauth/moodle-login/callback">
                                @error('MOODLE_OIDC_REDIRECT_URI')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror>
                            </div>
                        </div>
                        
                        <div class="row mb-3">
                            <label for="scope" class="col-sm-3 col-form-label">Scope</label>
                            <div class="col-sm-9">
                                <input type="text" class="form-control @error('MOODLE_OIDC_SCOPE') is-invalid @enderror"
                                       id="scope" name="MOODLE_OIDC_SCOPE"
                                       value="{{ old('MOODLE_OIDC_SCOPE', 'openid profile') }}"
                                       placeholder="openid profile">
                                @error('MOODLE_OIDC_SCOPE')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror>
                            </div>
                        </div>
                        
                        <div class="row mb-3">
                            <label for="token_expiry" class="col-sm-3 col-form-label">Token Expiry (seconds)</label>
                            <div class="col-sm-9">
                                <input type="number" class="form-control @error('MOODLE_OIDC_TOKEN_EXPIRY') is-invalid @enderror"
                                       id="token_expiry" name="MOODLE_OIDC_TOKEN_EXPIRY"
                                       value="{{ old('MOODLE_OIDC_TOKEN_EXPIRY', env('MOODLE_OIDC_TOKEN_EXPIRY', 300)) }}"
                                       min="60" max="86400">
                                @error('MOODLE_OIDC_TOKEN_EXPIRY')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror>
                            </div>
                        </div>
                        
                        <div class="row mb-3">
                            <div class="offset-sm-3 col-sm-9">
                                <button type="submit" class="btn btn-primary">
                                    Validate & Save Configuration
                                </button>
                                <a href="{{ route('home') }}" class="btn btn-link ms-2">Cancel</a>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
            
            <!-- Validation Results -->
            @if(session('oidc_validation'))
            <div class="card mt-4">
                <div class="card-header">
                    <h5>Validation Results</h5>
                </div>
                <div class="card-body">
                    @if(session('oidc_success'))
                    <div class="alert alert-success">
                        <strong>✓ Configuration validated successfully!</strong>
                        <p>All OIDC values are correctly configured.</p>
                        <p><strong>Issuer:</strong> {{ session('oidc_issuer') }}</p>
                        <p><strong>Client ID:</strong> {{ session('oidc_client_id') }}</p>
                    </div>
                    @else
                    <div class="alert alert-danger">
                        <strong>✗ Validation failed.</strong>
                        <p>{{ session('oidc_error') }}</p>
                    </div>
                    @endif
                    
                    <hr>
                    <p><a href="{{ route('admin.oidc-config') }}" class="btn btn-link">Try again</a></p>
                </div>
            </div>
            @endif
        </div>
    </div>
</div>
@endsection