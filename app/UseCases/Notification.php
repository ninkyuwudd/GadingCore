<?php

namespace App\UseCases;

use App\Constants\Role;
use App\Repositories\InboxRepository;
use App\Repositories\UserRepository;
use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class Notification {
    public UserRepository $userRepo;
    public InboxRepository $inboxRepo;

    public function __construct(UserRepository $userRepo, InboxRepository $inboxRepo)
    {
        $this->userRepo = $userRepo;
        $this->inboxRepo = $inboxRepo;
    }

    public function bookingNewEntry($user_id, $service_id, $booking_code)
    {
        try {
            $user = $this->userRepo->with('branches')->find($user_id);

            $branch_id = $user->branches->pluck('id');

            $inboxUsers = $this->userRepo->findUserByBranchesAndType($branch_id, Role::TYPE_ADMIN);

            $sendNotification = [];

            foreach ($inboxUsers as $inboxUser) {
                $this->saveInbox(
                    $inboxUser->id,
                    $user_id,
                    'NEW_BOOKING_ENTRY',
                    'Pemesanan Baru',
                    'Pemesanan baru dengan nomor ' . $booking_code . ' telah dibuat oleh ' . $user->name . '.',
                    [
                        'id' => $service_id,
                        'booking_code' => $booking_code
                    ]
                );

                foreach ($this->deviceTokens($inboxUser) as $deviceToken => $deviceType) {
                    $sendNotification[] = [
                        'type' => $deviceType,
                        'data' => [
                            'token' => $deviceToken,
                            'data' => [
                                'id' => $service_id,
                                'booking_code' => $booking_code
                            ],
                            'notification' => [
                                'title' => 'Pemesanan baru',
                                'body' => 'Pemesanan baru dengan nomor ' . $booking_code . ' telah dibuat oleh ' . $user->name . '.'
                            ]
                        ]
                    ];
                }
            }

            if (count($sendNotification) > 0) {
                $this->send($sendNotification);
            }
        } catch (\Throwable $e) { \Log::warning('Gagal memproses notifikasi', ['exception' => get_class($e)]); }
    }

    public function bookingAccepted($from_user_id, $user_customer_id, $user_admin_id, $service_id, $booking_code)
    {
        try {
            $userAdmin = $this->userRepo->findOne($user_admin_id);

            $user = $this->userRepo->with('branches')->find($user_customer_id);

            $branch_id = $user->branches->pluck('id');

            $inboxUsers = $this->userRepo->findUserByBranchesAndType($branch_id, Role::TYPE_HEAD_TECH);

            $inboxUsers->push($user);

            $sendNotification = [];

            foreach ($inboxUsers as $inboxUser) {
                if ($inboxUser->id === $user->id) {
                    $this->saveInbox(
                        $inboxUser->id,
                        $from_user_id,
                        'BOOKING_ACCEPTED',
                        'Pemesanan Diterima',
                        'Nomor pemesanan ' . $booking_code . ' diterima oleh Admin  ' . $userAdmin->name . '.',
                        [
                            'id' => $service_id,
                            'booking_code' => $booking_code
                        ]
                    );

                    foreach ($this->deviceTokens($inboxUser) as $deviceToken => $deviceType) {
                        $sendNotification[] = [
                            'type' => $deviceType,
                            'data' => [
                                'token' => $deviceToken,
                                'data' => [
                                    'id' => $service_id,
                                    'booking_code' => $booking_code
                                ],
                                'notification' => [
                                    'title' => 'Pemesanan baru',
                                    'body' => 'Pemesanan baru dengan nomor ' . $booking_code . ' diterima oleh Admin ' . $userAdmin->name . '.'
                                ]
                            ]
                        ];
                    }
                } else {
                    $this->saveInbox(
                        $inboxUser->id,
                        $from_user_id,
                        'BOOKING_ACCEPTED_FROM_ADMIN',
                        'Pemesanan Diterima',
                        'Nomor pemesanan ' . $booking_code . ' telah diterima dari ' . $user->name . '.',
                        [
                            'id' => $service_id,
                            'booking_code' => $booking_code
                        ]
                    );

                    foreach ($this->deviceTokens($inboxUser) as $deviceToken => $deviceType) {
                        $sendNotification[] = [
                            'type' => $deviceType,
                            'data' => [
                                'token' => $deviceToken,
                                'data' => [
                                    'id' => $service_id,
                                    'booking_code' => $booking_code
                                ],
                                'notification' => [
                                    'title' => 'Pemesanan baru',
                                    'body' => 'Pemesanan baru dengan nomor ' . $booking_code . ' telah diterima dari ' . $user->name . '.'
                                ]
                            ]
                        ];
                    }
                }
            }

            if (count($sendNotification) > 0) {
                $this->send($sendNotification);
            }
        } catch (\Throwable $e) { \Log::warning('Gagal memproses notifikasi', ['exception' => get_class($e)]); }
    }

    public function bookingAssignedTechnician($from_user_id, $user_technician_id, $user_customer_id, $user_admin_id, $service_id, $booking_code)
    {
        try {
            $userTech = $this->userRepo->findOne($user_technician_id);
            $userCustomer = $this->userRepo->findOne($user_customer_id);

            $inboxUsers = $this->userRepo->findWhereIn('id', [
                $user_admin_id
            ]);

            $inboxUsers->push($userTech);
            $inboxUsers->push($userCustomer);

            $sendNotification = [];

            foreach ($inboxUsers as $inboxUser) {
                if ($userTech->id === $inboxUser->id) {
                    $this->saveInbox(
                        $inboxUser->id,
                        $from_user_id,
                        'NEW_ASSIGN',
                        'Penugasan Teknisi',
                        'Nomor pemesanan ' . $booking_code . ' telah ditugaskan kepada Anda untuk pelanggan ' . $userCustomer->name . '.',
                        [
                            'id' => $service_id,
                            'booking_code' => $booking_code
                        ]
                    );

                    foreach ($this->deviceTokens($inboxUser) as $deviceToken => $deviceType) {
                        $sendNotification[] = [
                            'type' => $deviceType,
                            'data' => [
                                'token' => $deviceToken,
                                'data' => [
                                    'id' => $service_id,
                                    'booking_code' => $booking_code
                                ],
                                'notification' => [
                                    'title' => 'Penugasan Teknisi',
                                    'body' => 'Nomor pemesanan ' . $booking_code . ' telah ditugaskan kepada Anda untuk pelanggan ' . $userCustomer->name . '.'
                                ]
                            ]
                        ];
                    }
                } else {
                    $this->saveInbox(
                        $inboxUser->id,
                        $from_user_id,
                        'BOOKING_ASSIGNED_TECHNICIAN',
                        'Penugasan Teknisi',
                        'Nomor pemesanan ' . $booking_code . ' telah ditugaskan kepada teknisi  ' . $userTech->name . '.',
                        [
                            'id' => $service_id,
                            'booking_code' => $booking_code
                        ]
                    );

                    foreach ($this->deviceTokens($inboxUser) as $deviceToken => $deviceType) {
                        $sendNotification[] = [
                            'type' => $deviceType,
                            'data' => [
                                'token' => $deviceToken,
                                'data' => [
                                    'id' => $service_id,
                                    'booking_code' => $booking_code
                                ],
                                'notification' => [
                                    'title' => 'Penugasan Teknisi',
                                    'body' => 'Nomor pemesanan ' . $booking_code . ' telah ditugaskan kepada teknisi  ' . $userTech->name . '.'
                                ]
                            ]
                        ];
                    }
                }
            }

            if (count($sendNotification) > 0) {
                $this->send($sendNotification);
            }
        } catch (\Throwable $e) { \Log::warning('Gagal memproses notifikasi', ['exception' => get_class($e)]); }
    }

    public function technicianReAssign($from_user_id, $user_technician_id, $user_customer_id, $user_admin_id, $service_id, $booking_code, $previousTechnicianId = null)
    {
        try {
            $userTech = $this->userRepo->find($user_technician_id);

            $inboxUsers = $this->userRepo->findWhereIn('id', [
                $user_admin_id,
                $user_customer_id,
                $previousTechnicianId
            ]);

            $inboxUsers->push($userTech);
            $inboxUsers = $inboxUsers->filter()->unique('id');

            $sendNotification = [];

            foreach ($inboxUsers as $inboxUser) {
                $this->saveInbox(
                    $inboxUser->id,
                    $from_user_id,
                    'TECHNICIAN_REASSIGN',
                    'Penugasan Teknisi',
                    'Nomor pemesanan ' . $booking_code . ' telah dialihkan kembali kepada teknisi ' . $userTech->name . '.',
                  [
                        'id' => $service_id,
                        'booking_code' => $booking_code
                    ]
                );

                foreach ($this->deviceTokens($inboxUser) as $deviceToken => $deviceType) {
                    $sendNotification[] = [
                        'type' => $deviceType,
                        'data' => [
                            'token' => $deviceToken,
                            'data' => [
                                'id' => $service_id,
                                'booking_code' => $booking_code
                            ],
                            'notification' => [
                                'title' => 'Penugasan Teknisi',
                                'body' => 'Nomor pemesanan ' . $booking_code . ' telah dialihkan kembali kepada teknisi ' . $userTech->name . '.'
                            ]
                        ]
                    ];
                }
            }

            if (count($sendNotification) > 0) {
                $this->send($sendNotification);
            }
        } catch (\Throwable $e) { \Log::warning('Gagal memproses notifikasi', ['exception' => get_class($e)]); }
    }

    public function technicianStartService($from_user_id, $user_technician_id, $user_customer_id, $user_admin_id, $user_head_technician_id, $service_id, $booking_code)
    {
        try {
            $user = $this->userRepo->find($user_technician_id);

            $inboxUsers = $this->userRepo->findWhereIn('id', [
                $user_admin_id,
                $user_customer_id,
                $user_head_technician_id
            ]);

            $sendNotification = [];

            foreach ($inboxUsers as $inboxUser) {
                $this->saveInbox(
                    $inboxUser->id,
                    $from_user_id,
                    'TECHNICIAN_START_SERVICE',
                    'Pelayanan Dimulai',
                    'Layanan untuk nomor pemesanan ' . $booking_code . '  telah dimulai oleh teknisi ' . $user->name . '.',
                    [
                        'id' => $service_id,
                        'booking_code' => $booking_code
                    ]
                );

                foreach ($this->deviceTokens($inboxUser) as $deviceToken => $deviceType) {
                    $sendNotification[] = [
                        'type' => $deviceType,
                        'data' => [
                            'token' => $deviceToken,
                            'data' => [
                                'id' => $service_id,
                                'booking_code' => $booking_code
                            ],
                            'notification' => [
                                'title' => 'Pelayanan Dimulai',
                                'body' => 'Layanan untuk nomor pemesanan ' . $booking_code . '  telah dimulai oleh teknisi ' . $user->name . '.',
                            ]
                        ]
                    ];
                }
            }

            if (count($sendNotification) > 0) {
                $this->send($sendNotification);
            }
        } catch (\Throwable $e) { \Log::warning('Gagal memproses notifikasi', ['exception' => get_class($e)]); }
    }

    public function technicianFinishService($from_user_id, $user_technician_id, $user_customer_id, $user_admin_id, $user_head_technician_id, $service_id, $booking_code)
    {
        try {
            $user = $this->userRepo->find($user_technician_id);

            $inboxUsers = $this->userRepo->findWhereIn('id', [
                $user_admin_id,
                $user_customer_id,
                $user_head_technician_id
            ]);

            $sendNotification = [];

            foreach ($inboxUsers as $inboxUser) {
                if ($inboxUser->id === $user_customer_id) {
                    $this->saveInbox(
                        $inboxUser->id,
                        $from_user_id,
                        'TECHNICIAN_FINISH_SERVICE',
                        'Pelayanan Selesai',
                        'Layanan untuk nomor pemesanan ' . $booking_code . '  telah diselesaikan oleh teknisi ' . $user->name . '. Mohon periksa dan konfirmasi bahwa pekerjaan telah selesai.',
                        [
                            'id' => $service_id,
                            'booking_code' => $booking_code
                        ]
                    );

                    foreach ($this->deviceTokens($inboxUser) as $deviceToken => $deviceType) {
                        $sendNotification[] = [
                            'type' => $deviceType,
                            'data' => [
                                'token' => $deviceToken,
                                'data' => [
                                    'id' => $service_id,
                                    'booking_code' => $booking_code
                                ],
                                'notification' => [
                                    'title' => 'Pelayanan Selesai',
                                    'body' => 'Layanan untuk nomor pemesanan ' . $booking_code . '  telah diselesaikan oleh teknisi ' . $user->name . '. Mohon periksa dan konfirmasi bahwa pekerjaan telah selesai.',
                                ]
                            ]
                        ];
                    }
                } else {
                    $this->saveInbox(
                        $inboxUser->id,
                        $user_technician_id,
                        'TECHNICIAN_FINISH_SERVICE',
                        'Pelayanan Selesai',
                        'Layanan untuk nomor pemesanan ' . $booking_code . '  telah diselesaikan oleh teknisi ' . $user->name . '.',
                        [
                            'id' => $service_id,
                            'booking_code' => $booking_code
                        ]
                    );

                    foreach ($this->deviceTokens($inboxUser) as $deviceToken => $deviceType) {
                        $sendNotification[] = [
                            'type' => $deviceType,
                            'data' => [
                                'token' => $deviceToken,
                                'data' => [
                                    'id' => $service_id,
                                    'booking_code' => $booking_code
                                ],
                                'notification' => [
                                    'title' => 'Pelayanan Selesai',
                                    'body' => 'Layanan untuk nomor pemesanan ' . $booking_code . '  telah diselesaikan oleh teknisi ' . $user->name . '.',
                                ]
                            ]
                        ];
                    }
                }
            }

            if (count($sendNotification) > 0) {
                $this->send($sendNotification);
            }
        } catch (\Throwable $e) { \Log::warning('Gagal memproses notifikasi', ['exception' => get_class($e)]); }
    }

    public function customerApproveFinish($from_user_id, $user_customer_id, $user_technician_id, $user_admin_id, $user_head_technician_id, $service_id, $booking_code)
    {
        try {
            $user = $this->userRepo->find($user_customer_id);

            $inboxUsers = $this->userRepo->findWhereIn('id', [
                $user_admin_id,
                $user_technician_id,
                $user_head_technician_id
            ]);

            $sendNotification = [];

            foreach ($inboxUsers as $inboxUser) {
                $this->saveInbox(
                    $inboxUser->id,
                    $from_user_id,
                    'CUSTOMER_APPROVE_FINISH',
                    'Persetujuan Selesai',
                    'Nomor pemesanan ' . $booking_code . '  telah dikonfirmasi selesai oleh ' . $user->name . '.',
                    [
                        'id' => $service_id,
                        'booking_code' => $booking_code
                    ]
                );

                foreach ($this->deviceTokens($inboxUser) as $deviceToken => $deviceType) {
                    $sendNotification[] = [
                        'type' => $deviceType,
                        'data' => [
                            'token' => $deviceToken,
                            'data' => [
                                'id' => $service_id,
                                'booking_code' => $booking_code
                            ],
                            'notification' => [
                                'title' => 'Persetujuan Selesai',
                                'body' => 'Nomor pemesanan ' . $booking_code . '  telah dikonfirmasi selesai oleh ' . $user->name . '.',
                            ]
                        ]
                    ];
                }
            }

            if (count($sendNotification) > 0) {
                $this->send($sendNotification);
            }
        } catch (\Throwable $e) { \Log::warning('Gagal memproses notifikasi', ['exception' => get_class($e)]); }
    }

    public function scheduleChange($from_user_id, $user_customer_id, $service_id, $booking_code)
    {
        try {
            $sendNotification = [];

            $inboxUser = $this->userRepo->find($user_customer_id);

            $this->saveInbox(
                $user_customer_id,
                $from_user_id,
                'SCHEDULE_CHANGE',
                'Perubahan Jadwal',
                'Jadwal untuk nomor pemesanan ' . $booking_code . ' telah diubah.',
                [
                    'id' => $service_id,
                    'booking_code' => $booking_code
                ]
            );

            foreach ($this->deviceTokens($inboxUser) as $deviceToken => $deviceType) {
                $sendNotification[] = [
                    'type' => $deviceType,
                    'data' => [
                        'token' => $deviceToken,
                        'data' => [
                            'id' => $service_id,
                            'booking_code' => $booking_code
                        ],
                        'notification' => [
                            'title' => 'Perubahan Jadwal',
                            'body' => 'Jadwal untuk nomor pemesanan ' . $booking_code . ' telah diubah.',
                        ]
                    ]
                ];
            }

            if (count($sendNotification) > 0) {
                $this->send($sendNotification);
            }
        } catch (\Throwable $e) { \Log::warning('Gagal memproses notifikasi', ['exception' => get_class($e)]); }
    }

    /**
     * Push targets of a user: token => type (MOBILE app / WEB dashboard).
     */
    private function deviceTokens($user): array
    {
        $tokens = [];
        if ($user && !empty($user->device_token)) {
            $tokens[$user->device_token] = 'MOBILE';
        }
        if ($user && !empty($user->web_device_token)) {
            $tokens[$user->web_device_token] = $tokens[$user->web_device_token] ?? 'WEB';
        }
        return $tokens;
    }

    public function saveInbox($user_id, $from_user_id, $type, $title, $body, $data)
    {
        $this->inboxRepo->create([
            'id' => Str::uuid(),
            'user_id' => $user_id,
            'from_user_id' => $from_user_id,
            'type' => $type,
            'is_read' => false,
            'title' => $title,
            'body' => $body,
            'data' => json_encode($data ?? [])
        ]);
    }

    public function serviceStatusChanged($service, $fromUserId, string $title, string $action, array $additionalUserIds = [], array $additionalBranchIds = []): void
    {
        try {
            $customer = $this->userRepo->with('branches')->find($service->user_customer_id);
            $branchIds = $service->branch_id
                ? collect([$service->branch_id])
                : ($customer ? $customer->branches->pluck('id') : collect());
            $branchIds = $branchIds->merge($additionalBranchIds)->filter()->unique();
            // A customer may have no branch (none in their city): then every
            // admin is told, matching who can see such a request.
            $branchAdmins = $branchIds->isEmpty()
                ? \App\Entities\User::query()->where('type', Role::TYPE_ADMIN)->where('is_active', true)->get()
                : $this->userRepo->findUserByBranchesAndType($branchIds, Role::TYPE_ADMIN);
            $recipients = $this->userRepo->findWhereIn('id', array_values(array_filter([
                $service->user_customer_id, $service->user_admin_id, $service->user_head_technician_id, $service->user_technician_id,
                ...$additionalUserIds,
            ])))->merge($branchAdmins)
                ->merge($this->userRepo->findUserByBranchesAndType($branchIds, Role::TYPE_HEAD_TECH))
                ->filter(fn ($user) => $user && $user->is_active && $user->id !== $fromUserId)->unique('id');
            $body = 'Pemesanan ' . $service->booking_code . ' telah ' . $action . '.';
            $push = [];
            foreach ($recipients as $recipient) {
                $data = ['id' => $service->id, 'booking_code' => $service->booking_code];
                $type = 'SERVICE_STATUS_CHANGED';
                if ($title === 'Penugasan Teknisi') {
                    $type = $additionalUserIds ? 'TECHNICIAN_REASSIGN'
                        : ($recipient->id === $service->user_technician_id ? 'NEW_ASSIGN' : 'BOOKING_ASSIGNED_TECHNICIAN');
                }
                $this->saveInbox($recipient->id, $fromUserId, $type, $title, $body, $data);
                foreach ($this->deviceTokens($recipient) as $deviceToken => $deviceType) {
                    $push[] = ['type' => $deviceType, 'data' => ['token' => $deviceToken,
                        'data' => $data, 'notification' => ['title' => $title, 'body' => $body]]];
                }
            }
            if ($push) $this->send($push);
        } catch (\Throwable $e) {
            \Log::warning('Gagal membuat notifikasi status service', ['exception' => get_class($e), 'message' => $e->getMessage()]);
        }
    }

    public function send($notification) {
        try {
            $url = config('services.notification.url');
            if (!$url) {
                // No external gateway: send straight to Firebase if configured.
                $fcm = app(\App\Services\FcmService::class);
                if ($fcm->isConfigured()) {
                    $fcm->sendMany($notification);
                    return;
                }
                \Log::warning('Layanan push notifikasi belum dikonfigurasi. Isi FIREBASE_CREDENTIALS atau NOTIFICATION_URL.');
                return;
            }
            Http::timeout(5)->post(rtrim($url, '/') . '/notification', [
                'notification' => $notification
            ])->throw();
        } catch (\Throwable $e) {
            \Log::warning('Pengiriman push notifikasi gagal', ['exception' => get_class($e)]);
        }
    }
}
