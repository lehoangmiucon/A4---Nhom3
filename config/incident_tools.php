<?php

// Optional preparation suggestions. No stock, ownership or diagnosis is implied.
// Match normalized text from the ticket, never a database ID or an AI recommendation.
$projectorPower = 'khong (?:len|vao|co|bat duoc) nguon|mat nguon';
// “Không có tín hiệu đèn báo” describes the indicator, not the video input.
$videoSignal = 'no signal|khong nhan hdmi|(?:mat|khong (?:nhan|co)(?: duoc)?) tin hieu(?! (?:(?:tu|cua) )?(?:den|led|mang|lan|ethernet|wi ?fi)\b)';

return [
    'printer' => [
        'device' => '/\b(may in|printer)\b/',
        'issue_only' => true,
        'rules' => [
            [
                'symptom' => '/\b(?:(?:mat|loi|khong(?: the)?) ket noi(?: duoc)?(?: voi| toi)? (?:mang )?(?:wi ?fi|khong day|may (?:vi )?tinh|laptop|pc)|khong (?:nhan|tim thay|bat duoc) (?:mang )?wi ?fi)\b/',
                'exclude' => '/\b(?:da ket noi lai|da ket noi duoc|da in duoc|may in van (?:hoat dong binh thuong|in duoc))\b/',
                'items' => ['Laptop có Wi-Fi', 'cáp USB tương thích nếu máy in hỗ trợ'],
            ],
        ],
    ],
    'projector' => [
        'device' => '/\b(may chieu|projector)\b/',
        'rules' => [
            [
                'symptom' => '/\b(?:'.$projectorPower.')\b/',
                'exclude' => '/\b(?:(da|van|dang) (bat|len|co) nguon|den (bao )?(nguon )?(van )?sang|nguon (binh thuong|on dinh)|'.$videoSignal.')\b/',
                'items' => ['Đồng hồ đo điện', 'dây nguồn tương thích'],
            ],
            [
                'symptom' => '/\b(?:'.$videoSignal.')\b/',
                'exclude' => '/\b(?:'.$projectorPower.')\b/',
                'items' => ['Cáp tín hiệu tương thích', 'thiết bị phát hình ảnh để đối chiếu'],
            ],
        ],
    ],
    'computer' => [
        'device' => '/\b(may tinh|pc|may vi tinh)\b/',
        'rules' => [
            [
                'symptom' => '/\b(khong (len hinh|len man hinh|hien thi)|man hinh den|no signal)\b/',
                'exclude' => '/\b(mat nguon|khong (len nguon|khoi dong|co nguon))\b/',
                'items' => ['Cáp màn hình tương thích', 'màn hình thử nếu có'],
            ],
        ],
    ],
    'lan' => [
        'device' => '/\b(mang lan|mang day|mang co day|ethernet|cong lan|day mang|cap mang)\b/',
        'rules' => [
            [
                'symptom' => '/\b(mat (mang|ket noi)|khong (co mang|vao duoc mang|ket noi( duoc)?|nhan (day|cap) mang)|(?:mat|khong (?:co|nhan)(?: duoc)?) tin hieu (mang|lan|ethernet))\b/',
                'exclude' => '/\b(wi ?fi|khong day)\b/',
                'items' => ['Cáp mạng dự phòng', 'máy kiểm tra cáp mạng'],
            ],
        ],
    ],
    'microphone' => [
        'device' => '/\b(micro|mic|microphone)\b/',
        'rules' => [
            [
                'symptom' => '/\b(khong (co tieng|len tieng|co am thanh|thu duoc tieng)|mat tieng)\b/',
                'items' => ['Micro tương thích để thử', 'pin dự phòng nếu micro dùng pin'],
            ],
        ],
    ],
];
