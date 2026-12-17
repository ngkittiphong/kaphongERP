<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use App\Models\User;
use App\Models\UserProfile;
use App\Rules\ProfileImage;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use App\Services\ValidationRulesService;

class UserController
{  
    public function LogIn() {
        
        return view('user.login');
    }

    public function index()
    {
        return User::select(['id', 'email', 'username'])
            ->with(['profile', 'status'])
            ->orderBy('username')
            ->get();
    }

    public function signinProcess(Request $request)
    {
        $credentials = $request->validate([
            'username' => 'required|string|max:255',
            'password' => 'required|string|min:6',
        ]);

        try {
            $user = User::where('username', $credentials['username'])->first();

            if (! $user || ! Hash::check($credentials['password'], $user->password)) {
                \Log::warning('Login failed');

                return redirect('/user/login')
                    ->withErrors($user ? ['password' => 'Invalid password'] : ['username' => 'Invalid username'])
                    ->withInput($request->only('username'));
            }

            Auth::login($user);
            // SessionGuard has already migrated the session ID.
            session()->regenerateToken();
            session(['last_activity' => now()->timestamp]);
            \Log::info('Login successful', ['user_id' => $user->id]);

            if ($user->request_change_pass) {
                config(['session.lifetime' => 5]);
                session(['force_password_change' => true]);

                return redirect('/')->with('warning', 'You must change your password within 5 minutes or your session will expire.');
            }

            return redirect('/')->with('success', 'Login successful!');
        } catch (\Illuminate\Http\Exceptions\ThrottleRequestsException $e) {
            \Log::warning('Login rate limited');

            return redirect('/user/login')
                ->withErrors(['throttle' => 'Too many login attempts. Please try again later.'])
                ->withInput($request->only('username'));
        } catch (\Exception $e) {
            \Log::error('Unexpected error during login', ['exception_type' => $e::class]);

            return redirect('/user/login')
                ->withErrors(['general' => 'An error occurred. Please try again.'])
                ->withInput($request->only('username'));
        }
    }

    public function signOut(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect('/user/login');
    }

    public function forceChangePassword(Request $request)
    {
        $user = Auth::user();

        if (! $user || ! $user->request_change_pass) {
            return redirect('/');
        }

        $validated = $request->validate([
            // The forced-change form follows login. Verify the old password if a client sends it.
            'current_password' => ['sometimes', 'required', 'string', 'current_password'],
            'new_password' => ['required', 'string', 'min:6'],
            'new_password_confirmation' => ['required', 'same:new_password'],
        ]);

        $user->password = Hash::make($validated['new_password']);
        $user->request_change_pass = false;
        $user->save();

        // Reset session timeout to normal duration after successful password change
        config(['session.lifetime' => 120]); // Reset to default 2 hours
        session()->forget(['force_password_change', 'last_activity']);

        Auth::loginUsingId($user->id);

        return redirect('/')
            ->with('status', __t('auth.password_changed_successfully', 'Password changed successfully.'));
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(),
            ValidationRulesService::getUserCreationRules(),
            ValidationRulesService::getUserCreationMessages()
        );

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed. Please check your input.',
                'errors' => $validator->errors()
            ], 422);
        }

        // Use database transaction to ensure both user and profile are created together
        // If profile creation fails, user creation will be rolled back
        try {
            $user = DB::transaction(function () use ($request) {
                // 2) Create the user
                $user = User::create([
                    'username'       => $request->username,
                    'email'          => $request->email,
                    'password'       => Hash::make($request->password),
                    'user_type_id'   => $request->user_type_id,
                    'user_status_id' => $request->user_status_id,
                ]);

                // 3) Create the profile
                // Determine a unique profile number
                $requestedProfileNo = $request->input('profile_no');
                if (empty($requestedProfileNo) || UserProfile::where('profile_no', $requestedProfileNo)->exists()) {
                    $generated = UserProfile::generateProfileNo();
                    $requestedProfileNo = $generated;
                }

                $user->profile()->create([
                    'profile_no'     => $requestedProfileNo,
                    'nickname'       => $request->nickname       ?? '',
                    'card_id_no'     => $request->card_id_no     ?? '',
                    'fullname_th'    => $request->fullname_th    ?? '',
                    'fullname_en'    => $request->fullname_en    ?? '',
                    'prefix_en'      => $request->prefix_en      ?? '',
                    'prefix_th'      => $request->prefix_th      ?? '',
                    'birth_date'     => $this->nullableDate($request->birth_date),
                    'description'    => $request->description    ?? '',
                    'avatar'         => $request->avatar         ?? '',
                    'sign_img'       => $request->sign_img       ?? '',
                ]);

                return $user;
            });
        } catch (\Exception $e) {
            \Log::error('Error creating user and profile', ['exception_type' => $e::class]);
            return response()->json([
                'message' => 'Error creating user and profile',
                'error' => 'Unable to complete the request.'
            ], 500);
        }

        // 4) Return JSON or redirect
        return response()->json([
            'message' => 'User and profile created successfully!',
            'user_id' => $user->id,
        ], 201);
    }

    public function update(Request $request, $id)
    {
        // 1) Validate the request using centralized rules
        $validator = Validator::make($request->all(),
            ValidationRulesService::getUserUpdateRules($id),
            array_replace(ValidationRulesService::getUserCreationMessages(), [
                'nickname.max' => __('user-management.nickname_max', locale: session('locale')),
            ])
        );

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed. Please check your input.',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            // 2) Find the user
            $user = User::findOrFail($id);
        } catch (\Exception $e) {
            \Log::error('Error finding user', ['exception_type' => $e::class]);
            return response()->json([
                'message' => 'Error finding user',
                'error' => 'Unable to complete the request.'
            ], 404);
        }

        try {
            // 3) Update the user basic information
            $user->update([
                'user_type_id'   => $request->user_type_id,
                'user_status_id' => $request->user_status_id,
            ]);

            // 4) Update the profile
            $user->profile()->update([
                'nickname'       => $request->nickname       ?? '',
                'card_id_no'     => $request->card_id_no     ?? '',
                'fullname_th'    => $request->fullname_th    ?? '',
                'fullname_en'    => $request->fullname_en    ?? '',
                'prefix_en'      => $request->prefix_en      ?? '',
                'prefix_th'      => $request->prefix_th      ?? '',
                'birth_date'     => $this->nullableDate($request->birth_date),
                'description'    => $request->description    ?? '',
                'avatar'         => $request->avatar         ?? '',
                'sign_img'       => $request->sign_img       ?? '',
            ]);
        } catch (\Exception $e) {
            \Log::error('Error updating user', ['exception_type' => $e::class]);
            return response()->json([
                'message' => 'Error updating user profile',
                'error' => 'Unable to complete the request.'
            ], 500);
        }

        // 4) Return JSON or redirect
        return response()->json([
            'message' => 'User and profile updated successfully!',
            'user_id' => $user->id,
        ], 200);
    }

    /**
     * Change user password
     * 
     * @param Request $request
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function changePassword(Request $request, $id)
    {
        $validator = Validator::make($request->all(),
            ValidationRulesService::getPasswordChangeRules(),
            ValidationRulesService::getPasswordChangeMessages()
        );

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed. Please check your input.',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $user = User::findOrFail($id);
            
            $user->password = Hash::make($request->new_password);
            
            // Set the request_change_pass flag based on the checkbox value
            $user->request_change_pass = $request->has('request_change_pass') && $request->request_change_pass;
            
            $user->save();

            // Verify the password was stored correctly
            $verificationCheck = Hash::check($request->new_password, $user->fresh()->password);

            if (!$verificationCheck) {
                throw new \Exception('Password verification failed after change');
            }

            return response()->json([
                'message' => 'Password changed successfully!',
                'user_id' => $user->id,
            ], 200);
            
        } catch (\Exception $e) {
            \Log::error('Error changing password', ['exception_type' => $e::class]);
            return response()->json([
                'message' => 'Error changing password',
                'error' => 'Unable to complete the request.'
            ], 500);
        }
    }

    private function profileImageData(mixed $file): ?string
    {
        if (! $file instanceof UploadedFile || ! $file->isValid() || $file->getSize() > ProfileImage::MAX_BYTES) {
            return null;
        }

        return 'data:'.$file->getMimeType().';base64,'.base64_encode($file->get());
    }

    public function uploadAvatar(Request $request)
    {
        try {
            // Get the authenticated user
            $user = Auth::user();
            
            // Accept multiple Slim payload shapes
            $base64Image = null;

            // 1) Preferred: JSON string under 'output'
            $outputJson = $request->input('output');
            if (is_string($outputJson) && $outputJson !== '') {
                $decoded = json_decode($outputJson, true);
                if (is_array($decoded)) {
                    $base64Image = data_get($decoded, 'output.image')
                        ?? data_get($decoded, 'output.data')
                        ?? data_get($decoded, 'image')
                        ?? data_get($decoded, 'data');
                    // Slim sometimes sends only a field name containing the actual base64 value
                    if (!$base64Image) {
                        $fieldName = data_get($decoded, 'output.field');
                        if (is_string($fieldName) && $fieldName !== '') {
                            $base64Image = $request->input($fieldName);
                            if (!$base64Image && $request->hasFile($fieldName)) {
                                $file = $request->file($fieldName);
                                $base64Image = $this->profileImageData($file);
                            }
                        }
                    }
                }
            }

            // 2) Alternate field name used by Slim: 'input'
            if (!$base64Image) {
                $inputJson = $request->input('input');
                if (is_string($inputJson) && $inputJson !== '') {
                    $decoded = json_decode($inputJson, true);
                    if (is_array($decoded)) {
                        $base64Image = data_get($decoded, 'output.image')
                            ?? data_get($decoded, 'output.data')
                            ?? data_get($decoded, 'image')
                            ?? data_get($decoded, 'data');
                    }
                }
            }

            // 3) Raw field 'image' or 'avatar'
            if (!$base64Image) {
                $base64Image = $request->input('image') ?? $request->input('avatar');
            }

            // 4) File upload scenario (Slim can send a file under 'slim' key)
            if (
                !$base64Image &&
                ($request->hasFile('slim') || $request->hasFile('avatar'))
            ) {
                $file = $request->file('slim') ?? $request->file('avatar');
                $base64Image = $this->profileImageData($file);
            }

            if (empty($base64Image)) {
                return response()->json([
                    'success' => false,
                    'message' => 'No image data provided'
                ], 400);
            }

            if (Validator::make(['avatar' => $base64Image], ['avatar' => new ProfileImage])->fails()) {
                return response()->json(['success' => false, 'message' => 'Invalid avatar image'], 422);
            }

            // Update user's profile with base64 image data
            $user->profile()->update([
                'avatar' => $base64Image
            ]);

            \Log::debug('Avatar updated successfully for user: ' . $user->id);

            return response()->json([
                'success' => true,
                'message' => 'Avatar updated successfully',
                'path' => $base64Image
            ]);

        } catch (\Exception $e) {
            \Log::error('Avatar upload error', ['exception_type' => $e::class]);
            return response()->json([
                'success' => false,
                'message' => 'Error uploading avatar'
            ], 500);
        }
    }

    public function uploadSignature(Request $request)
    {
        try {

            $user = Auth::user();
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthenticated'
                ], 401);
            }

            $base64Image = null;

            $outputJson = $request->input('output');
            if (is_string($outputJson) && $outputJson !== '') {
                $decoded = json_decode($outputJson, true);
                if (is_array($decoded)) {
                    $base64Image = data_get($decoded, 'output.image')
                        ?? data_get($decoded, 'output.data')
                        ?? data_get($decoded, 'image')
                        ?? data_get($decoded, 'data');
                    if (!$base64Image) {
                        $fieldName = data_get($decoded, 'output.field');
                        if (is_string($fieldName) && $fieldName !== '') {
                            $base64Image = $request->input($fieldName);
                            if (!$base64Image && $request->hasFile($fieldName)) {
                                $file = $request->file($fieldName);
                                $base64Image = $this->profileImageData($file);
                            }
                        }
                    }
                }
            }

            if (!$base64Image) {
                $inputJson = $request->input('input');
                if (is_string($inputJson) && $inputJson !== '') {
                    $decoded = json_decode($inputJson, true);
                    if (is_array($decoded)) {
                        $base64Image = data_get($decoded, 'output.image')
                            ?? data_get($decoded, 'output.data')
                            ?? data_get($decoded, 'image')
                            ?? data_get($decoded, 'data');
                    }
                }
            }

            if (!$base64Image) {
                $base64Image = $request->input('image') ?? $request->input('signature') ?? $request->input('sign_img');
            }

            if (!$base64Image && ($request->hasFile('signature') || $request->hasFile('slim'))) {
                $file = $request->file('signature') ?? $request->file('slim');
                $base64Image = $this->profileImageData($file);
            }

            if (empty($base64Image)) {
                return response()->json([
                    'success' => false,
                    'message' => 'No image data provided'
                ], 400);
            }

            if (Validator::make(['signature' => $base64Image], ['signature' => new ProfileImage])->fails()) {
                return response()->json(['success' => false, 'message' => 'Invalid signature image'], 422);
            }

            $user->profile()->update([
                'sign_img' => $base64Image
            ]);

            \Log::debug('Signature updated successfully for user: ' . $user->id);

            return response()->json([
                'success' => true,
                'message' => 'Signature updated successfully',
                'path' => $base64Image
            ]);

        } catch (\Exception $e) {
            \Log::error('Signature upload error', ['exception_type' => $e::class]);
            return response()->json([
                'success' => false,
                'message' => 'Error uploading signature'
            ], 500);
        }
    }

    public function deleteAvatar(Request $request)
    {
        try {
            $user = Auth::user();
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthenticated'
                ], 401);
            }

            // Set avatar to null
            $user->profile()->update([
                'avatar' => null
            ]);

            \Log::debug('Avatar deleted successfully for user: ' . $user->id);

            return response()->json([
                'success' => true,
                'message' => 'Avatar deleted successfully'
            ]);

        } catch (\Exception $e) {
            \Log::error('Avatar delete error', ['exception_type' => $e::class]);
            return response()->json([
                'success' => false,
                'message' => 'Error deleting avatar'
            ], 500);
        }
    }

    public function deleteSignature(Request $request)
    {
        try {
            $user = Auth::user();
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthenticated'
                ], 401);
            }

            // Set signature to null
            $user->profile()->update([
                'sign_img' => null
            ]);

            \Log::debug('Signature deleted successfully for user: ' . $user->id);

            return response()->json([
                'success' => true,
                'message' => 'Signature deleted successfully'
            ]);

        } catch (\Exception $e) {
            \Log::error('Signature delete error', ['exception_type' => $e::class]);
            return response()->json([
                'success' => false,
                'message' => 'Error deleting signature'
            ], 500);
        }
    }

    public function updateNickname(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'nickname' => 'required|string|max:255'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid nickname',
                    'errors' => $validator->errors()
                ], 422);
            }

            $user = Auth::user();
            
            // Update the nickname in the profile
            $user->profile()->update([
                'nickname' => $request->nickname
            ]);

            \Log::debug('Nickname updated successfully for user: ' . $user->id);

            return response()->json([
                'success' => true,
                'message' => 'Nickname updated successfully',
                'nickname' => $request->nickname
            ]);

        } catch (\Exception $e) {
            \Log::error('Nickname update error', ['exception_type' => $e::class]);
            return response()->json([
                'success' => false,
                'message' => 'Error updating nickname'
            ], 500);
        }
    }

    /**
     * Change current user's password
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function changePasswordProfile(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'current_password' => 'required|string',
                'new_password' => 'required|string|min:8',
                'confirm_password' => 'required|same:new_password',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $user = Auth::user();
            
            // Verify current password
            if (!Hash::check($request->current_password, $user->password)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Current password is incorrect',
                    'errors' => [
                        'current_password' => ['The current password is incorrect.']
                    ]
                ], 422);
            }

            // Update the password
            $user->password = Hash::make($request->new_password);
            $user->save();

            \Log::debug('Password changed successfully for user: ' . $user->id);

            return response()->json([
                'success' => true,
                'message' => 'Password changed successfully'
            ]);

        } catch (\Exception $e) {
            \Log::error('Password change error', ['exception_type' => $e::class]);
            return response()->json([
                'success' => false,
                'message' => 'Error changing password'
            ], 500);
        }
    }

    private function nullableDate($value)
    {
        if (is_null($value)) {
            return null;
        }
        $trimmed = trim((string) $value);
        if ($trimmed === '') {
            return null;
        }
        // Accept common formats; let Carbon parse valid dates, otherwise null
        try {
            return \Carbon\Carbon::parse($trimmed);
        } catch (\Throwable $e) {
            return null;
        }
    }
}
