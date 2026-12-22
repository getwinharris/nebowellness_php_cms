<?php // Decorative artwork uses the installation palette without loading branded assets. ?>
<svg class="auth-landscape" aria-hidden="true" viewBox="0 0 640 460" preserveAspectRatio="xMidYMid slice" focusable="false">
    <defs>
        <linearGradient id="account-mist" x2="0" y2="1">
            <stop stop-color="var(--color-primary)" stop-opacity=".52"/>
            <stop offset="1" stop-color="var(--color-primary)" stop-opacity=".08"/>
        </linearGradient>
        <clipPath id="account-sky"><path d="M0 0H640V104L611 89 537 138 509 127 453 162 424 150 353 189 260 109 242 114 218 96 119 159 85 141 0 200Z"/></clipPath>
        <g id="account-fir">
            <path d="M-1 0v-45h2V0zm1-62-7 22 4-2-8 16 5-2-10 16 16-5 16 5L6-28l5 2-8-16 4 2Z"/>
        </g>
    </defs>
    <circle clip-path="url(#account-sky)" cx="406" cy="145" r="86" fill="var(--color-secondary)" opacity=".55"/>
    <g fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round">
        <path d="M231 80q10-2 16 5 3-9 14-12m-63 16q6-2 11 3 2-6 8-9m49-42q5-1 8 3 3-6 8-7"/>
    </g>
    <path fill="url(#account-mist)" d="M0 200 85 141 119 159 218 96 242 114 260 109 353 189 424 150 453 162 509 127 537 138 611 89 640 104V327H0Z"/>
    <path fill="#fff" opacity=".64" d="m164 131 54-35 24 18 18-5 45 39-43-24-7 13-26-19-6 12-11-11-39 28 15-21Z"/>
    <path fill="var(--color-primary)" opacity=".42" d="M0 251Q108 192 205 224C298 248 336 197 401 209C488 233 526 166 640 151V306H0Z"/>
    <path fill="var(--color-secondary)" opacity=".54" d="M0 176Q86 213 147 209C245 204 248 273 393 269L481 293H0Z"/>
    <path fill="currentColor" opacity=".72" d="M640 218Q562 216 471 257Q421 280 297 290H640Z"/>
    <path fill="var(--color-primary)" opacity=".27" d="M0 290H640V460H0Z"/>
    <path fill="#fff" opacity=".72" d="m197 298 275-3-21 4-95 2 73 3-125 4 21-5Zm137 18 118-2-23 4-34 1 28 3-99 3 24-5ZM160 355l195-9-53 7 115-2-221 11Z"/>
    <g fill="currentColor">
        <path d="M0 224Q58 258 122 262T273 293H0Zm640 89Q573 300 523 338T340 393Q191 410 111 460H640Z"/>
        <?php foreach ([[12,242,1.5],[37,258,1],[65,264,1.55],[87,266,.82],[108,270,1.2],[126,277,.63],[151,278,.85],[178,282,.51],[452,372,.55],[477,365,.88],[500,359,1.5],[526,348,1.1],[554,333,1.9],[583,329,1.4],[610,322,2.4],[635,320,1.75]] as [$x,$y,$scale]): ?>
            <use href="#account-fir" transform="translate(<?= $x ?> <?= $y ?>) scale(<?= $scale ?>)"/>
        <?php endforeach; ?>
        <path opacity=".82" d="M0 363Q110 351 217 408T475 460H0Z"/>
    </g>
</svg>
