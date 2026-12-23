<?php

namespace App\Http\Controllers;
use App\Models\User;
use App\Models\ContactUs;
use App\Models\Team;
use App\Models\League;
use App\Models\Fixture;
use App\Models\FixtureEvent;
use App\Models\FixtureStatistic;
use App\Models\FixtureLineup;
use App\Models\Player;
use App\Models\Standing;
use App\Models\Admin;
use App\Models\UserFavoriteTeam;
use App\Models\FixturePlayerVote;
use App\Models\Notification;
use App\Models\TeamVotes;
use App\Models\FixtureOdd;
use App\Models\Transaction;
use App\Models\UserCard;
use App\Models\BettingResult;
use App\Models\ConnectedAccount;
use App\Models\JackpotEntry;
use App\Models\VersusMatch;
use App\Models\AgentNote;
use App\Mail\SendCustomMail;
use App\Models\AgentClient;
use Illuminate\Support\Facades\Mail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Bus\DispatchesJobs;





abstract class Controller
{
    use AuthorizesRequests, DispatchesJobs, ValidatesRequests;

    
    public function __construct(){
        $this->User = new User();
        $this->ContactUs = new ContactUs();
        $this->League = new League();
        $this->Team = new Team();
        $this->Fixture = new Fixture();
        $this->FixtureEvent = new FixtureEvent();
        $this->FixtureStatistic = new FixtureStatistic();
        $this->FixtureLineup = new FixtureLineup();
        $this->Player = new Player();
        $this->Standing = new Standing();
        $this->Admin = new Admin();
        $this->UserFavoriteTeam = new UserFavoriteTeam();
        $this->FixturePlayerVote = new FixturePlayerVote();
        $this->Notification = new Notification();
        $this->TeamVotes = new TeamVotes();
        $this->FixtureOdd = new FixtureOdd();
        $this->Transaction = new Transaction();
        $this->UserCard = new UserCard();
        $this->BettingResult = new BettingResult();
        $this->ConnectedAccount = new ConnectedAccount();
        $this->JackpotEntry = new JackpotEntry();
        $this->VersusMatch = new VersusMatch();
        $this->AgentNote = new AgentNote();
        $this->AgentClient = new AgentClient();

    }
    

    protected function validateRequest(Request $request, array $rules, array $messages = [])
    {
        $validator = Validator::make($request->all(), $rules, $messages);
    
        if ($validator->fails()) {
            abort(response()->json([
                'success' => 0,
                'status'  => 400,
                'message' => $validator->errors()->first(),
                'errors'  => $validator->errors(),
            ], 400));
        }
    
        return $validator->validated();
    }
    
     public function statusCode($message)
    {
        return $message == 'success' ? (int) 200 : (int) 400;
    }
    
    public function generateOtp(){
        $otp = rand(1111,9999);
        return $otp;
    }

    public function sendResponse($result)
    {
        return response()->json($result, $result['status']);
    }

    protected function encryptToken($user)
    {
        return $user->createToken('hebe')->plainTextToken;
    }

    protected function decryptToken()
    {
        $user = Auth::user();
        if ($user) {
            return $user;
        } else {
            $response = [
                'status' => 401,
                'message' => __('messages.tokenExpired'),
            ];
            print_r(json_encode($response, JSON_PRETTY_PRINT));
            exit();
        }
    }

    public function pagination($limit, $request)
    {
        $pageNo = $request->pageNo;
        $offset = $pageNo * $limit;
        return $offset;
    }

    public function uploadSingleFile($image, $folder, $request)
    {
        $fileName = time() . '_' . $request->$image->hashName();
        $basename = pathinfo($request->$image->getClientOriginalName(), PATHINFO_FILENAME);
        $filePath = $request->file($image)->storeAs("uploads/$folder", $fileName, 'public');
        if ($filePath) {
            return ["success" => 1, "fileName" => $fileName, "basename" => $basename];
        } else {
            return ["success" => 0, "message" => __('messages.wrong')];
        }
    }

    public function UploadMultipleFiles($image, $folder, $request)
    {
        $arr = [];
        if (!empty($request->file('images'))) {
            if (count($request->file('images')) <= 6) {
                foreach ($request->file('images') as $key => $file) {
                    $fileName = time() . '_' . $file->hashName();
                    $basename = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
                    $filePath = $file->storeAs("uploads/$folder", $fileName, 'public');
                    $arr['image'] = $fileName;
                    $images[] = $arr;
                    //array_push($arr, $fileName);
                }
                $response = [
                    "success" => 1,
                    "images" => $images,
                ];
            } else {
                $response = [
                    "success" => 0,
                    "message" => __('messages.imageExcedLimit'),
                ];
            }
        } else {
            $response = [
                "status" => 0,
                "message" => __('messages.fileNotFound'),
            ];
        }
        return $response;
    }

       public static function unlinkFile($folder,$imageName)
    {
        if(Storage::disk('public')->exists('uploads/'.$folder.'/'.$imageName)){
            Storage::disk('public')->delete('uploads/'.$folder.'/'.$imageName);
            $response = [
                'status' => 200,
                'message' => 'File deleted successfully',
            ];
        }
        else{
            $response = [
                'status' => 400,
                'message' => 'File does not exists.',
            ];
        }
        return $response;
    }

    public function arrayCallback($array, $addArray)
    {
        $array = array_map(function ($arr) use ($addArray) {
            return $arr + $addArray;
        }, $array);
        return $array;
    }

    public function stringCallback($string, $addArray, $key)
    {
        $str = explode(',', $string);
        foreach ($str as $dt) {
            $array[$key] = $dt;
            $data[] = $array;
        }
        $data = array_map(function ($arr) use ($addArray) {
            return $arr + $addArray;
        }, $data);
        return $data;
    }
    public function sendEmail($email, $data)
    {
        try {
            Mail::to($email)->send(new ForgotPassword($data));
            $response = [
                "success" => 1,
            ];
        } catch (\Exception $e) {
            $response = [
                "success" => 0,
                "message" => $e->getMessage(),
            ];
        }
        return $response;
    }
    
    public function sendreply($subject, $body, $mailto)
        {
            try {
                Mail::to($mailto)->send(new SendCustomMail($subject, $body));
    
                return ["success" => 1, "message" => 'Email sent successfully'];
            } catch (\Exception $e) {
                
                \Log::error('Error sending email: ' . $e->getMessage());
                
                return ["success" => 0, "message" => 'Failed to send email. Please try again.'];
            }
        }
        
         public function sendNotification($type, $data)
    {
        try {
            $title = "Hebe";
            $msg = $data['message'];
    

          $notifyData = [
            'message'    => $msg,
            'receiverID' => $data['receiverID'],
            'senderID'   => $data['senderID'] ?? null,
            'type'       => $type,
            'job_id'     => $data['job_id'] ?? null,
            'is_read'    => 0
        ];

        \App\Models\Notification::create($notifyData);

        $userData = User::find($data['receiverID']);
        if (!$userData) {
            throw new \Exception("User not found.");
        }

        $deviceType  = $userData->device_type ?? "web";
        $deviceToken = $userData->device_token;

        if (empty($deviceToken)) {
            throw new \Exception("Device token is missing for the user.");
        }

        // Common payload to be sent inside "data"
        $payload = [
            'title'      => $title,
            'message'    => $msg,
            'receiverID' => (string) $data['receiverID'],
            'senderID'   => (string) ($data['senderID'] ?? '0'),
            'type'       => (string) $type
        ];

       if ($deviceType == "android") {
    $message = [
        'token' => $deviceToken,
        'notification' => [ 
            'title' => $title,
            'body'  => $msg
        ],
        'data' => $payload // 
    ];
} else {

            $message = [
                'token' => $deviceToken,
                'notification' => [
                    'title' => $title,
                    'body'  => $msg
                ],
                'data' => $payload ?? []
            ];
        }


       

            // Generate Firebase JWT
            $serviceAccountPath = storage_path('app/public/firebase/firebase.json');
         
            $serviceAccount = json_decode(file_get_contents($serviceAccountPath), true);
            
            $clientEmail = $serviceAccount['client_email'];
            $privateKey = $serviceAccount['private_key'];
            $projectId = $serviceAccount['project_id'];
    
            $token = [
                'iss' => $clientEmail,
                'sub' => $clientEmail,
                'aud' => 'https://fcm.googleapis.com/',
                'iat' => time(),
                'exp' => time() + 3600,
            ];
    
            $jwt = \Firebase\JWT\JWT::encode($token, $privateKey, 'RS256');
    
            // FCM endpoint
            $url = "https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send";
    
            // HTTP Request
            $response = \Illuminate\Support\Facades\Http::withHeaders([
                'Authorization' => 'Bearer ' . $jwt,
                'Content-Type' => 'application/json',
            ])->post($url, [
                'message' => $message
            ]);
            
            if ($response->successful()) {
                
                return [
                    'status' => 'success',
                    'message' => 'Notification sent successfully.',
                    'response' => $response->json()
                ];
            }
    
            throw new \Exception("Failed to send notification: " . $response->body());
        } catch (\Exception $e) {
            return [
                'status' => 'error',
                'message' => $e->getMessage()
            ];
        }
    }
}
