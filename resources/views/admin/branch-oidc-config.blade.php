@extends('layouts.app')

@section('content')
<div class="container-fluid mt-4">
    <div class="row">
        <div class="col-12">
            <h2>Branch OIDC Single Sign-On Configuration</h2>
            
            <p class="text-muted small">
                Configure OIDC credentials per branch. Each campus/branch can have
                its own Moodle OIDC client for single sign-on.
            </p>
            
            <div class="card mt-3">
                <div class="card-header">
                    <h5>Branch: {{ $branch->code }} - {{ $branch->name }}</h5>
                </div>
                <div class="card-body">
                    <p class="text-muted small">
                        Current configuration (from .env if no branch-specific values):
                    </p>
                    
                    <table class="table table-striped table-sm mb-3">
                        <thead>
                            <tr>
                                <th>Setting</th>
                                <th>Value</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>Issuer URL</td>
                                <td><code>{{ $envValues['issuer'] }}</code></td>
                            </tr>
                            <tr>
                                <td>Client ID</td>
                                <td><code>{{ $envValues['client_id'] }}</code></td>
                            </tr>
                            <tr>
                                <td>Client Secret</td>
                                <td><code>{{ $envValues['client_secret'] }}</code> <small class="text-muted">(hidden for security)</small></td>
                            </tr>
                            <tr>
                                <td>Redirect URI</td>
                                <td><code>{{ $envValues['redirect_uri'] }}</code></td>
                            </tr>
                            <tr>
                                <td>Scope</td>
                                <td><code>{{ $envValues['scope'] }}</code></td>
                            </tr>
                            <tr>
                                <td>Token Expiry</td>
                                <td><code>{{ $envValues['token_expiry'] }}</code> (seconds)</td>
                            </tr>
                        </tbody>
                    </table>
                    
                    <h6>Moodle Setup Notes:</h6>
                    <ul class="list-unstyled small">
                        <li>The <strong>Redirect URI</strong> must exactly match the callback route.</li>
                        <li>The <strong>Issuer URL</strong> is the base URL of the Moodle OIDC provider.</li>
                        <li>After saving in Moodle, note the <strong>Client ID</strong> and <strong>Client Secret</strong>.</li>
                        <li>Each branch can have different credentials for multi-tenant setups.</li>
                    </ul>
                    
                    {{ $message ? '<div class="alert alert-success mt-3">' . $message . '</div>' : '' }}
                    
                    <form method="POST" action="{{ route('admin.branch-oidc-config.save', $branch->id) }}">
                        @csrf
                        
                        <div class="row mb-3">
                            <label for="issuer" class="col-sm-3 col-form-label">Issuer URL</label>
                            <div class="col-sm-9">
                                <input type="text" class="form-control @error('MOODLE_OIDC_ISSUER') is-invalid @enderror'
                                       id="issuer" name="MOODLE_OIDC_ISSUER"
                                       value="{{ old('MOODLE_OIDC_ISSUER', $envValues['issuer']) }}"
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
                                       value="{{ old('MOODLE_OIDC_CLIENT_ID', $envValues['client_id']) }}"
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
                                       value="{{ old('MOODLE_OIDC_CLIENT_SECRET', $envValues['client_secret']) }}"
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
                                       value="{{ old('MOODLE_OIDC_REDIRECT_URI', $envValues['redirect_uri']) }}"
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
                                       value="{{ old('MOODLE_OIDC_SCOPE', $envValues['scope']) }}"
                                       placeholder="openid profile">
                                @error('MOODLE_OIDC_SCOPE')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror>
                            </div>
                        </div>
                        
                        <div class="row mb-3">
                            <label for="token_expiry" class="col-sm-3 col-form-label">Token Expiry (seconds)</label>
                            <div class="col-sm-9">
                                <input
