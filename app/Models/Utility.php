<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Illuminate\Support\Facades\Mail;
use App\Mail\CommonEmailTemplate;
use Twilio\Rest\Client;
use Illuminate\Support\Facades\Auth;
use Spatie\GoogleCalendar\Event;
use Illuminate\Support\Carbon;
use NuvemFiscal;
use GuzzleHttp;

class Utility extends Model
{
    public static $states = [
        '--', 'AC', 'AL', 'AP', 'AM', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MT', 'MS', 'MG', 'PA', 'PB', 'PR', 'PE', 'PI', 'RJ', 'RN', 'RS', 'RO', 'RR', 'SC', 'SP', 'SE', 'TO'
    ];

    public static function settings(): array
    {
        static $cached = null;
        if ($cached === null) {
            $cached = Setting::pluck('value', 'key')->toArray();
        }
        return $cached;
    }

    public static function priceFormat($price)
    {
        return "R$ " . number_format($price, 2, ",", ".");
    }

    public static function timeFormat($time)
    {
        return date('H:i', strtotime($time));
    }

    public static function invoiceNumberFormat($settings, $number)
    {

        return $settings["invoice_prefix"] . sprintf("%05d", $number);
    }

    public static function quoteNumberFormat($settings, $number)
    {

        return $settings["quote_prefix"] . sprintf("%05d", $number);
    }

    public static function salesorderNumberFormat($settings, $number)
    {

        return $settings["salesorder_prefix"] . sprintf("%05d", $number);
    }

    public static function dateFormat($date)
    {
        $settings['site_date_format'] = 'd-m-Y';
        return date($settings['site_date_format'], strtotime($date));
    }

    public static function human_bytes($bytes)
    {
        if ($bytes <= 0) return '0 B';
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $pow = min(floor(log($bytes, 1024)), count($units) - 1);
        return number_format($bytes / pow(1024, $pow), $pow ? 2 : 0) . ' ' . $units[$pow];
    }

    // get font-color code accourding to bg-color
    public static function hex2rgb($hex)
    {
        $hex = str_replace("#", "", $hex);

        if (strlen($hex) == 3) {
            $r = hexdec(substr($hex, 0, 1) . substr($hex, 0, 1));
            $g = hexdec(substr($hex, 1, 1) . substr($hex, 1, 1));
            $b = hexdec(substr($hex, 2, 1) . substr($hex, 2, 1));
        } else {
            $r = hexdec(substr($hex, 0, 2));
            $g = hexdec(substr($hex, 2, 2));
            $b = hexdec(substr($hex, 4, 2));
        }
        $rgb = array(
            $r,
            $g,
            $b,
        );

        //return implode(",", $rgb); // returns the rgb values separated by commas
        return $rgb; // returns an array with the rgb values
    }

    public static function getFontColor($color_code)
    {
        $rgb = self::hex2rgb($color_code);
        $R = $G = $B = $C = $L = $color = '';

        $R = (floor($rgb[0]));
        $G = (floor($rgb[1]));
        $B = (floor($rgb[2]));

        $C = [
            $R / 255,
            $G / 255,
            $B / 255,
        ];

        for ($i = 0; $i < count($C); ++$i) {
            if ($C[$i] <= 0.03928) {
                $C[$i] = $C[$i] / 12.92;
            } else {
                $C[$i] = pow(($C[$i] + 0.055) / 1.055, 2.4);
            }
        }

        $L = 0.2126 * $C[0] + 0.7152 * $C[1] + 0.0722 * $C[2];

        if ($L > 0.179) {
            $color = 'black';
        } else {
            $color = 'white';
        }

        return $color;
    }

    public static function addNewData()
    {
        \Artisan::call('cache:forget spatie.permission.cache');
        \Artisan::call('cache:clear');
        $usr = \Auth::user();
        $arrPermissions = [
            'Manage Immobile.php',
            'Create Immobile.php',
            'Edit Immobile.php',
            'Delete Immobile.php',
            'Show Immobile.php',

            'Manage Renter',
            'Create Renter',
            'Edit Renter',
            'Delete Renter',
            'Show Renter',

            'Manage Owner',
            'Create Owner',
            'Edit Owner',
            'Delete Owner',
            'Show Owner',

            'Manage Contracts',
            'Create Contracts',
            'Edit Contracts',
            'Delete Contracts',
            'Show Contracts',

            'Manage Receipt',
            'Create Receipt',
            'Edit Receipt',
            'Delete Receipt',
            'Show Receipt',

            'Manage Event',
            'Create Event',
            'Edit Event',
            'Delete Event',
            'Show Event',
        ];
        foreach ($arrPermissions as $ap) {
            // check if permission is not created then create it.
            $permission = Permission::where('name', 'LIKE', $ap)->first();
            if (empty($permission)) {
                Permission::create(['name' => $ap]);
            }
        }

        $ownerRole = Role::where('name', 'LIKE', 'Owner')->where('created_by', '=', $usr->createId())->first();
        $ownerPermissions = $ownerRole->getPermissionNames()->toArray();
        $ownerNewPermission = [
            'Manage Immobile.php',
            'Create Immobile.php',
            'Edit Immobile.php',
            'Delete Immobile.php',
            'Show Immobile.php',

            'Manage Renter',
            'Create Renter',
            'Edit Renter',
            'Delete Renter',
            'Show Renter',

            'Manage Owner',
            'Create Owner',
            'Edit Owner',
            'Delete Owner',
            'Show Owner',

            'Manage Contracts',
            'Create Contracts',
            'Edit Contracts',
            'Delete Contracts',
            'Show Contracts',

            'Manage Receipt',
            'Create Receipt',
            'Edit Receipt',
            'Delete Receipt',
            'Show Receipt',

            'Manage Event',
            'Create Event',
            'Edit Event',
            'Delete Event',
            'Show Event',

            'Manage User',
            'Create User',
            'Edit User',
            'Delete User',
            'Show User',

            'Manage Role',
            'Create Role',
            'Edit Role',
            'Delete Role',
            'Show Role',
        ];
        foreach ($ownerNewPermission as $op) {
            // check if permission is not assign to owner then assign.
            if (!in_array($op, $ownerPermissions)) {
                $permission = Permission::findByName($op);
                $ownerRole->givePermissionTo($permission);
            }
        }
    }

    public static function getDateFormated($date, $time = false)
    {
        if (!empty($date) && $date != '0000-00-00') {
            if ($time == true) {
                return date("d M Y H:i A", strtotime($date));
            } else {
                return date("d M Y", strtotime($date));
            }
        } else {
            return '';
        }
    }

    public static function save_pdf($pdf, $name, $path)
    {
        try {
            $settings = Utility::getStorageSetting();

            if (!empty($settings['storage_setting'])) {

                if ($settings['storage_setting'] == 'wasabi') {

                    config(
                        [
                            'filesystems.disks.wasabi.key' => $settings['wasabi_key'],
                            'filesystems.disks.wasabi.secret' => $settings['wasabi_secret'],
                            'filesystems.disks.wasabi.region' => $settings['wasabi_region'],
                            'filesystems.disks.wasabi.bucket' => $settings['wasabi_bucket'],
                            'filesystems.disks.wasabi.endpoint' => 'https://s3.' . $settings['wasabi_region'] . '.wasabisys.com'
                        ]
                    );

                    $max_size = !empty($settings['wasabi_max_upload_size']) ? $settings['wasabi_max_upload_size'] : '2048';
                    $mimes = !empty($settings['wasabi_storage_validation']) ? $settings['wasabi_storage_validation'] : '';
                } else if ($settings['storage_setting'] == 's3') {
                    config(
                        [
                            'filesystems.disks.s3.key' => $settings['s3_key'],
                            'filesystems.disks.s3.secret' => $settings['s3_secret'],
                            'filesystems.disks.s3.region' => $settings['s3_region'],
                            'filesystems.disks.s3.bucket' => $settings['s3_bucket'],
                            'filesystems.disks.s3.use_path_style_endpoint' => false,
                        ]
                    );
                    $max_size = !empty($settings['s3_max_upload_size']) ? $settings['s3_max_upload_size'] : '2048';
                    $mimes = !empty($settings['s3_storage_validation']) ? $settings['s3_storage_validation'] : '';
                } else {
                    $max_size = !empty($settings['local_storage_max_upload_size']) ? $settings['local_storage_max_upload_size'] : '2048';

                    $mimes = !empty($settings['local_storage_validation']) ? $settings['local_storage_validation'] : '';
                }


                $file = $pdf;

                if ($settings['storage_setting'] == 'local') {
                    $pdf->move(storage_path($path), $name);
                    $path = $path . $name;
                } else if ($settings['storage_setting'] == 'wasabi') {

                    $path = \Storage::disk('wasabi')->putFileAs(
                        $path,
                        $file,
                        $name
                    );

                    // $path = $path.$name;

                } else if ($settings['storage_setting'] == 's3') {

                    $path = \Storage::disk('s3')->putFileAs(
                        $path,
                        $file,
                        $name
                    );
                    // $path = $path.$name;
                    // dd($path);
                }


                $res = [
                    'flag' => 1,
                    'msg' => 'success',
                    'url' => $path
                ];
                return $res;
            } else {
                $res = [
                    'flag' => 0,
                    'msg' => __('Please set proper configuration for storage.'),
                ];
                return $res;
            }
        } catch (\Exception $e) {
            $res = [
                'flag' => 0,
                'msg' => $e->getMessage(),
            ];
            return $res;
        }
    }

    public static function upload_file($request, $key_name, $name, $path, $custom_validation = [])
    {
        try {
            $settings = Utility::getStorageSetting();
            //    dd($settings);

            if (!empty($settings['storage_setting'])) {

                if ($settings['storage_setting'] == 'wasabi') {

                    config(
                        [
                            'filesystems.disks.wasabi.key' => $settings['wasabi_key'],
                            'filesystems.disks.wasabi.secret' => $settings['wasabi_secret'],
                            'filesystems.disks.wasabi.region' => $settings['wasabi_region'],
                            'filesystems.disks.wasabi.bucket' => $settings['wasabi_bucket'],
                            'filesystems.disks.wasabi.endpoint' => 'https://s3.' . $settings['wasabi_region'] . '.wasabisys.com'
                        ]
                    );

                    $max_size = !empty($settings['wasabi_max_upload_size']) ? $settings['wasabi_max_upload_size'] : '2048';
                    $mimes = !empty($settings['wasabi_storage_validation']) ? $settings['wasabi_storage_validation'] : '';
                } else if ($settings['storage_setting'] == 's3') {
                    config(
                        [
                            'filesystems.disks.s3.key' => $settings['s3_key'],
                            'filesystems.disks.s3.secret' => $settings['s3_secret'],
                            'filesystems.disks.s3.region' => $settings['s3_region'],
                            'filesystems.disks.s3.bucket' => $settings['s3_bucket'],
                            'filesystems.disks.s3.use_path_style_endpoint' => false,
                        ]
                    );
                    $max_size = !empty($settings['s3_max_upload_size']) ? $settings['s3_max_upload_size'] : '2048';
                    $mimes = !empty($settings['s3_storage_validation']) ? $settings['s3_storage_validation'] : '';
                } else {
                    $max_size = !empty($settings['local_storage_max_upload_size']) ? $settings['local_storage_max_upload_size'] : '2048';

                    $mimes = !empty($settings['local_storage_validation']) ? $settings['local_storage_validation'] : '';
                }


                $file = $request->$key_name;


                if (count($custom_validation) > 0) {
                    $validation = $custom_validation;
                } else {

                    $validation = [
                        'mimes:' . $mimes,
                        'max:' . $max_size,
                    ];
                }
                $validator = \Validator::make($request->all(), [
                    $key_name => $validation
                ]);

                if ($validator->fails()) {
                    $res = [
                        'flag' => 0,
                        'msg' => $validator->messages()->first(),
                    ];
                    return $res;
                } else {

                    $name = $name;

                    if ($settings['storage_setting'] == 'local') {
                        $request->$key_name->move(storage_path($path), $name);
                        $path = $path . $name;
                    } else if ($settings['storage_setting'] == 'wasabi') {

                        $path = \Storage::disk('wasabi')->putFileAs(
                            $path,
                            $file,
                            $name
                        );

                        // $path = $path.$name;

                    } else if ($settings['storage_setting'] == 's3') {

                        $path = \Storage::disk('s3')->putFileAs(
                            $path,
                            $file,
                            $name
                        );
                        // $path = $path.$name;
                        // dd($path);
                    }


                    $res = [
                        'flag' => 1,
                        'msg' => 'success',
                        'url' => $path
                    ];
                    return $res;
                }
            } else {
                $res = [
                    'flag' => 0,
                    'msg' => __('Please set proper configuration for storage.'),
                ];
                return $res;
            }
        } catch (\Exception $e) {
            $res = [
                'flag' => 0,
                'msg' => $e->getMessage(),
            ];
            return $res;
        }
    }


    public static function get_file($path)
    {
        $settings = Utility::getStorageSetting();

        try {
            if ($settings['storage_setting'] == 'wasabi') {
                config(
                    [
                        'filesystems.disks.wasabi.key' => $settings['wasabi_key'],
                        'filesystems.disks.wasabi.secret' => $settings['wasabi_secret'],
                        'filesystems.disks.wasabi.region' => $settings['wasabi_region'],
                        'filesystems.disks.wasabi.bucket' => $settings['wasabi_bucket'],
                        'filesystems.disks.wasabi.endpoint' => 'https://s3.' . $settings['wasabi_region'] . '.wasabisys.com'
                    ]
                );
            } elseif ($settings['storage_setting'] == 's3') {
                config(
                    [
                        'filesystems.disks.s3.key' => $settings['s3_key'],
                        'filesystems.disks.s3.secret' => $settings['s3_secret'],
                        'filesystems.disks.s3.region' => $settings['s3_region'],
                        'filesystems.disks.s3.bucket' => $settings['s3_bucket'],
                        'filesystems.disks.s3.use_path_style_endpoint' => false,
                    ]
                );
            }

            return \Storage::disk($settings['storage_setting'])->url($path);
        } catch (\Throwable $th) {
            return '';
        }
    }

    public static function colorCodeData($type)
    {
        if ($type == 'event') {
            return 1;
        } elseif ($type == 'zoom_meeting') {
            return 2;
        } elseif ($type == 'task') {
            return 3;
        } elseif ($type == 'appointment') {
            return 11;
        } elseif ($type == 'rotas') {
            return 3;
        } elseif ($type == 'holiday') {
            return 4;
        } elseif ($type == 'call') {
            return 10;
        } elseif ($type == 'meeting') {
            return 5;
        } elseif ($type == 'leave') {
            return 6;
        } elseif ($type == 'work_order') {
            return 7;
        } elseif ($type == 'lead') {
            return 7;
        } elseif ($type == 'deal') {
            return 8;
        } elseif ($type == 'interview_schedule') {
            return 9;
        } else {
            return 11;
        }
    }

    public static $colorCode = [
        1 => 'event-warning',
        2 => 'event-secondary',
        3 => 'event-success',
        4 => 'event-warning',
        5 => 'event-danger',
        6 => 'event-dark',
        7 => 'event-black',
        8 => 'event-info',
        9 => 'event-secondary',
        10 => 'event-success',
        11 => 'event-warning',

    ];

    public static function googleCalendarConfig()
    {
        $setting = Utility::settings();
        $path = storage_path($setting['google_calender_json_file']);
        config([
            'google-calendar.default_auth_profile' => 'service_account',
            'google-calendar.auth_profiles.service_account.credentials_json' => $path,
            'google-calendar.auth_profiles.oauth.credentials_json' => $path,
            'google-calendar.auth_profiles.oauth.token_json' => $path,
            'google-calendar.calendar_id' => isset($setting['google_clender_id']) ? $setting['google_clender_id'] : '',
            'google-calendar.user_to_impersonate' => '',

        ]);
    }


    public static function getCalendarData($type)
    {
        Self::googleCalendarConfig();
        $data = Event::get();

        $type = Self::colorCodeData($type);
        // dd(Self::colorCodeData($type));
        // dd($data);
        $arrayJson = [];
        foreach ($data as $val) {
            // dd($val);
            $end_date = date_create($val->endDateTime);
            date_add($end_date, date_interval_create_from_date_string("1 days"));

            // dd($val->colorId=="$type");
            if ($val->colorId == "$type") {

                $arrayJson[] = [
                    "id" => $val->id,
                    "title" => $val->summary,
                    "start" => $val->startDateTime,
                    "end" => date_format($end_date, "Y-m-d H:i:s"),
                    "className" => Self::$colorCode[$type],
                    // "textColor" => '#FFF',
                    "allDay" => true,
                ];
                // dd($val);
            }
            // dd($arrayJson);
        }

        return $arrayJson;
    }

    public static function addCalendarData($request, $type)
    {

        // dd($request->all());
        Self::googleCalendarConfig();

        $event = new Event();
        $event->name = $request->title;
        // dd($event->name);
        // dd()
        $event->startDateTime = Carbon::parse($request->start_date);
        $event->endDateTime = Carbon::parse($request->end_date);
        $event->colorId = Self::colorCodeData($type);
        // dd(Self::colorCodeData($type));

        $event->save();
    }

    public static function GetCacheSize()
    {
        $file_size = 0;
        foreach (\File::allFiles(storage_path('/framework')) as $file) {
            $file_size += $file->getSize();
        }
        $file_size = number_format($file_size / 1000000, 4);
        return $file_size;
    }

    public static function webhookSetting($module)
    {
        $webhook = Webhook::where('module', $module)->where('created_by', '=', \Auth::user()->creatorId())->first();
        // dd($webhook);
        if (!empty($webhook)) {
            $url = $webhook->url;
            $method = $webhook->method;
            $reference_url = "https://$_SERVER[HTTP_HOST]$_SERVER[REQUEST_URI]";

            $data['method'] = $method;
            $data['reference_url'] = $reference_url;
            $data['url'] = $url;
            return $data;
        }
        return false;
    }

    public static function WebhookCall($url = null, $parameter = null, $method = 'POST')
    {

        if (!empty($url) && !empty($parameter)) {
            try {

                $curlHandle = curl_init($url);
                curl_setopt($curlHandle, CURLOPT_POSTFIELDS, $parameter);
                curl_setopt($curlHandle, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($curlHandle, CURLOPT_CUSTOMREQUEST, strtoupper($method));
                $curlResponse = curl_exec($curlHandle);
                curl_close($curlHandle);
                if (empty($curlResponse)) {
                    return true;
                } else {
                    return false;
                }
            } catch (\Throwable $th) {
                return false;
            }
        } else {
            return false;
        }
    }

    public static function get_oauth2_token($auth_url, $client_id, $client_secret, $scope)
    {
        $curl = curl_init();
        curl_setopt($curl, CURLOPT_URL, $auth_url);
        curl_setopt($curl, CURLOPT_POST, TRUE);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, TRUE);
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query(array(
            'grant_type' => 'client_credentials',
            'scope' => $scope,
        )));

        $headers[] = "Authorization: Basic " . base64_encode($client_id . ":" . $client_secret);
        $headers[] = "Content-Type: application/x-www-form-urlencoded";
        curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);

        $response = curl_exec($curl);
        $err = curl_error($curl);

        curl_close($curl);
        if ($err) {
            echo "cURL Error #:" . $err;
        } else {
            return json_decode($response);
        }
    }

    public static function ConsultaCEP($cep)
    {
        $token = self::get_oauth2_token(
            'https://auth.nuvemfiscal.com.br/oauth/token',
            'qDDB01KJag2yWCGukwBn',
            'yAuOoJdE1Bx1AQMMaM6nbhLtgOftixRHZJ0m2NjO',
            'cep' // defina o scope a ser usado
        );

        $config = NuvemFiscal\Configuration::getDefaultConfiguration()->setAccessToken($token->access_token);

        $apiInstance = new NuvemFiscal\Api\CepApi(
            new GuzzleHttp\Client(),
            $config
        );

        $cep = self::OnlyNumbers($cep);

        return $apiInstance->consultarCep($cep);
    }

    public static function ConsultaCNPJ($cnpj)
    {
        $token = self::get_oauth2_token(
            'https://auth.nuvemfiscal.com.br/oauth/token',
            'qDDB01KJag2yWCGukwBn',
            'yAuOoJdE1Bx1AQMMaM6nbhLtgOftixRHZJ0m2NjO',
            'cnpj' // defina o scope a ser usado
        );

        $config = NuvemFiscal\Configuration::getDefaultConfiguration()->setAccessToken($token->access_token);

        $apiInstance = new NuvemFiscal\Api\CnpjApi(
            new GuzzleHttp\Client(),
            $config
        );

        $cnpj = self::OnlyNumbers($cnpj);

        return $apiInstance->consultarCnpj($cnpj);
    }

    public static function formataTelefone($numero)
    {
        if (strlen($numero) <> 0) {
            if (strlen($numero) == 11) {
                $novo = substr_replace($numero, '(', 0, 0);
                $novo = substr_replace($novo, ') ', 3, 0);
                $novo = substr_replace($novo, '-', -4, 0);
            } else {
                $novo = substr_replace($numero, '(', 0, 0);
                $novo = substr_replace($novo, ') ', 3, 0);
                $novo = substr_replace($novo, '-', -4, 0);
            }
            return $novo;
        } else {
            return '';
        }

    }

    public static function formataCPFCNPJ($numero)
    {
        if (strlen($numero) <> 0) {
            if (strlen($numero) == 11) {
                $novo = substr_replace($novo, '.', 4, 0);
                $novo = substr_replace($novo, '.', 8, 0);
                $novo = substr_replace($novo, '-', 12, 0);
            } else {
                $novo = substr_replace($numero, '.', 3, 0);
                $novo = substr_replace($novo, '.', 7, 0);
                $novo = substr_replace($novo, '/', 11, 0);
                $novo = substr_replace($novo, '-', 16, 0);
            }
            return $novo;
        } else {
            return '';
        }

    }

    public static function OnlyNumbers($texto)
    {
        $int = preg_replace('/[^0-9]/', '', $texto);
        return $int;
    }

    public static function uf($value)
    {
        if (is_null($value) || $value == '') {
            return '';
        } else {
            $states = ['--', 'AC', 'AL', 'AP', 'AM', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MT', 'MS', 'MG', 'PA', 'PB', 'PR', 'PE', 'PI', 'RJ', 'RN', 'RS', 'RO', 'RR', 'SC', 'SP', 'SE', 'TO'];
            return $states[$value];
        }
    }

    public static function ufs()
    {
        $states = ['--', 'AC', 'AL', 'AP', 'AM', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MT', 'MS', 'MG', 'PA', 'PB', 'PR', 'PE', 'PI', 'RJ', 'RN', 'RS', 'RO', 'RR', 'SC', 'SP', 'SE', 'TO'];
        return $states;
    }

    public static function UpdateReceipts(): void
    {
        DB::update('
UPDATE receipts r
INNER JOIN (
  SELECT receipt_id, SUM(valor) as total
  FROM events
  GROUP BY receipt_id
) e ON r.id = e.receipt_id
SET r.valor = e.total');

    }

    public static function isweekend($date)
    {
        $date = strtotime($date);
        $date = date("l", $date);
        $date = strtolower($date);

        if ($date == "saturday" || $date == "sunday") {
            return "true";
        } else {
            return "false";
        }
    }

    public static function formataCEP($cep)
    {
        $int = preg_replace('/[^0-9]/', '', $cep);
        return substr($int, 0, 5) . '-' . substr($int, 5, 3);
    }

    public static function formataCPF($cpf)
    {
        $int = preg_replace('/[^0-9]/', '', $cpf);
        return substr($int, 0, 3) . '.' . substr($int, 3, 3) . '.' . substr($int, 6, 3) . '-' . substr($int, 9, 2);
    }

    public static function RetornarMesAno()
    {
        switch (Carbon::now()->month) {
            case(1):
                return 'Janeiro - 2023';
                break;
            case(2):
                return 'Fevereiro - 2023';
                break;
            case(3):
                return 'Março - 2023';
                break;
            case(4):
                return 'Abril - 2023';
                break;
            case(5):
                return 'Maio - 2023';
                break;
            case(6):
                return 'Junho - 2023';
                break;
            case(7):
                return 'Julho - 2023';
                break;
            case(8):
                return 'Agosto - 2023';
                break;
            case(9):
                return 'Setembro - 2023';
                break;
            case(10):
                return 'Outubro - 2023';
                break;
            case(11):
                return 'Novembro - 2023';
                break;
            case(12):
                return 'Dezembro - 2023';
                break;
        }
    }

    public static function traduzirRole($role)
    {
        switch ($role) {
            case "Manage Immobile":
                return "Gerencia imóveis";
            case "Manage User":
                return "Gerencia usuários";
            case "Manage Role":
                return "Gerencia funções";
            case "Manage Renter":
                return "Gerencia locatários";
            case "Manage Owner":
                return "Gerencia proprietários";
            case "Manage Contract":
                return "Gerencia contratos";
            case "Manage Receipt":
                return "Gerencia recibos";

            case "Create Immobile":
                return "Cria imóveis";
            case "Create User":
                return "Cria usuários";
            case "Create Role":
                return "Cria funções";
            case "Create Renter":
                return "Cria locatários";
            case "Create Owner":
                return "Cria proprietários";
            case "Create Contract":
                return "Cria contratos";
            case "Create Receipt":
                return "Cria recibos";

            case "Edit Immobile":
                return "Edita imóveis";
            case "Edit User":
                return "Edita usuários";
            case "Edit Role":
                return "Edita funções";
            case "Edit Renter":
                return "Edita locatários";
            case "Edit Owner":
                return "Edita proprietários";
            case "Edit Contract":
                return "Edita contratos";
            case "Edit Receipt":
                return "Edita recibos";

            case "Delete Immobile":
                return "Exclui imóveis";
            case "Delete User":
                return "Exclui usuários";
            case "Delete Role":
                return "Exclui funções";
            case "Delete Renter":
                return "Exclui locatários";
            case "Delete Owner":
                return "Exclui proprietários";
            case "Delete Contract":
                return "Exclui contratos";
            case "Delete Receipt":
                return "Exclui recibos";

            case "Show Immobile":
                return "Acessa imóveis";
            case "Show User":
                return "Acessa usuários";
            case "Show Role":
                return "Acessa funções";
            case "Show Renter":
                return "Acessa locatários";
            case "Show Owner":
                return "Acessa proprietários";
            case "Show Contract":
                return "Acessa contratos";
            case "Show Receipt":
                return "Acessa recibos";
        }
    }

    public static function userAddress()
    {
        $user = \Auth::user();
        $user = $user->address . ', ' . $user->number . ' - ' . $user->neighborhood . ', ' . $user->city . ' - ' . \App\Models\Utility::uf($user->state) . ',
            ' . (\App\Models\Utility::formataCEP($user->cep));
        return $user;
    }

    public static function generateGameUrl(Game $game)
    {
        $driveUrl = 'https://docs.google.com/uc?export=download&id=';
        $host = url('/');

        if (str_starts_with($game->url, 'http')) {
            return $game->url . '#' . urlencode(str_replace('#', '', $game->filename));
        }

        if (str_starts_with($game->url, '/')) {
            return $host . $game->url . '#' . urlencode(str_replace('#', '', $game->filename));
        }

        return $driveUrl . $game->url . '#' . urlencode(str_replace('#', '', $game->filename));
    }

    public function tinfoilLogin($username, $password)
    {
        $user = User::where('username', $username)->where('tinfoilpassword', $password)->First();
        return $user;
    }
}
