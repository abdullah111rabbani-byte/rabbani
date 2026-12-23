<?php
declare(strict_types=1);
/**
 * Interactive Vector Men's Suit & Shalwar/Trouser Measurement Reference Diagram.
 * Each measurement guide line carries data-guide="<field_key>" and lights up when focused!
 */
?>
<div class="gs-diagram-card">
  <div class="d-flex justify-content-between align-items-center mb-2">
    <div>
      <div class="gs-eyebrow">Visual Reference</div>
      <h6 class="gs-serif text-white mb-0">Men's Suit Measurement Guide</h6>
    </div>
    <span class="badge bg-dark border border-warning text-warning" id="diagUnitBadge">in</span>
  </div>

  <div class="gs-diagram-readout">
    <span id="diagActiveLabel" class="text-warning fw-semibold">Hover or focus any field</span>
    <span id="diagActiveVal" class="fw-bold text-white tabular-nums">—</span>
  </div>

  <svg class="gs-suit-svg" id="suitMeasurementSvg" viewBox="0 0 360 470" fill="none" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="Men's Suit and Shalwar Measurement Diagram">
    <!-- Subtle backdrop grid -->
    <defs>
      <linearGradient id="suitBodyFill" x1="0" y1="0" x2="0" y2="1">
        <stop offset="0%" stop-color="#222938"/>
        <stop offset="100%" stop-color="#141821"/>
      </linearGradient>
    </defs>

    <!-- UPPER GARMENT (Coat / Kameez silhouette) -->
    <g id="suitUpperSilhouette">
      <!-- Head/neck hint -->
      <path d="M158 26 C158 14, 202 14, 202 26 L202 44 C202 48, 198 52, 180 52 C162 52, 158 48, 158 44 Z" fill="#1a202c" stroke="rgba(212,175,55,0.35)" stroke-width="1.2"/>
      <!-- Jacket / Kameez body & sleeves -->
      <path d="M154 44 L102 64 L66 196 L94 205 L118 118 L118 258 C142 264, 218 264, 242 258 L242 118 L266 205 L294 196 L258 64 L206 44 L180 62 Z"
            fill="url(#suitBodyFill)" stroke="rgba(212,175,55,0.48)" stroke-width="1.6" stroke-linejoin="round"/>
      <!-- Center placket / lapel hint -->
      <path d="M180 62 L180 260" stroke="rgba(212,175,55,0.22)" stroke-width="1.1" stroke-dasharray="4 3"/>
      <path d="M154 44 L178 96 L180 62" stroke="rgba(212,175,55,0.32)" stroke-width="1.2"/>
      <path d="M206 44 L182 96 L180 62" stroke="rgba(212,175,55,0.32)" stroke-width="1.2"/>
      <circle cx="180" cy="148" r="2.2" fill="rgba(212,175,55,0.5)"/>
      <circle cx="180" cy="178" r="2.2" fill="rgba(212,175,55,0.5)"/>
    </g>

    <!-- LOWER GARMENT (Shalwar / Trouser silhouette) -->
    <g id="suitLowerSilhouette">
      <path d="M124 290 L236 290 L248 446 L202 446 L180 348 L158 446 L112 446 Z"
            fill="url(#suitBodyFill)" stroke="rgba(212,175,55,0.48)" stroke-width="1.6" stroke-linejoin="round"/>
      <rect x="124" y="290" width="112" height="10" rx="2" fill="#1e2432" stroke="rgba(212,175,55,0.35)" stroke-width="1"/>
    </g>

    <!-- Section labels -->
    <text x="16" y="34" fill="#8f8b80" font-size="9" font-weight="700" letter-spacing="1.4">UPPER / SUIT</text>
    <text x="16" y="296" fill="#8f8b80" font-size="9" font-weight="700" letter-spacing="1.4">SHALWAR / TROUSER</text>

    <!-- Guide Lines (14 measurements!) -->
    <!-- Neck -->
    <g class="m-guide" data-guide="neck">
      <ellipse cx="180" cy="40" rx="24" ry="8" stroke-width="1.6" fill="none" stroke-dasharray="3 2"/>
      <line x1="204" y1="40" x2="292" y2="26" stroke-width="1.2"/>
      <text x="296" y="29">Neck</text>
    </g>
    <!-- Collar -->
    <g class="m-guide" data-guide="collar">
      <path d="M154 45 Q180 62 206 45" stroke-width="2" fill="none"/>
      <line x1="154" y1="45" x2="72" y2="46" stroke-width="1.2"/>
      <text x="22" y="49">Collar</text>
    </g>
    <!-- Ban -->
    <g class="m-guide" data-guide="ban">
      <path d="M158 32 Q180 42 202 32" stroke-width="2" fill="none"/>
      <line x1="202" y1="32" x2="292" y2="44" stroke-width="1.2"/>
      <text x="296" y="47">Ban</text>
    </g>
    <!-- Shoulder -->
    <g class="m-guide" data-guide="shoulder">
      <line x1="102" y1="64" x2="258" y2="64" stroke-width="1.8"/>
      <circle cx="102" cy="64" r="3.5"/><circle cx="258" cy="64" r="3.5"/>
      <text x="155" y="59">Shoulder</text>
    </g>
    <!-- Armhole -->
    <g class="m-guide" data-guide="armhole">
      <path d="M104 66 Q128 96 118 122" stroke-width="2" fill="none"/>
      <circle cx="118" cy="122" r="3"/>
      <line x1="112" y1="98" x2="54" y2="92" stroke-width="1.2"/>
      <text x="10" y="95">Armhole</text>
    </g>
    <!-- Sleeves -->
    <g class="m-guide" data-guide="sleeves">
      <line x1="264" y1="68" x2="300" y2="194" stroke-width="1.8" stroke-dasharray="4 2"/>
      <circle cx="264" cy="68" r="3"/><circle cx="300" cy="194" r="3"/>
      <text x="303" y="138">Sleeves</text>
    </g>
    <!-- Chest -->
    <g class="m-guide" data-guide="chest">
      <line x1="118" y1="116" x2="242" y2="116" stroke-width="2"/>
      <circle cx="118" cy="116" r="3.5"/><circle cx="242" cy="116" r="3.5"/>
      <text x="165" y="111">Chest</text>
    </g>
    <!-- Waist (Suit) -->
    <g class="m-guide" data-guide="waist">
      <line x1="118" y1="176" x2="242" y2="176" stroke-width="2"/>
      <circle cx="118" cy="176" r="3.5"/><circle cx="242" cy="176" r="3.5"/>
      <text x="150" y="171">Waist (Suit)</text>
    </g>
    <!-- Hip -->
    <g class="m-guide" data-guide="hip">
      <line x1="118" y1="230" x2="242" y2="230" stroke-width="2"/>
      <circle cx="118" cy="230" r="3.5"/><circle cx="242" cy="230" r="3.5"/>
      <text x="171" y="225">Hip</text>
    </g>
    <!-- Length -->
    <g class="m-guide" data-guide="length">
      <line x1="48" y1="48" x2="48" y2="260" stroke-width="1.8" stroke-dasharray="4 3"/>
      <circle cx="48" cy="48" r="3"/><circle cx="48" cy="260" r="3"/>
      <text x="12" y="158">Length</text>
    </g>

    <!-- Upper Waist (belt / kameez-trouser junction) -->
    <g class="m-guide" data-guide="upper_waist">
      <line x1="124" y1="286" x2="236" y2="286" stroke-width="2"/>
      <circle cx="124" cy="286" r="3.2"/><circle cx="236" cy="286" r="3.2"/>
      <line x1="236" y1="286" x2="278" y2="282" stroke-width="1.2"/>
      <text x="281" y="285">Upper Waist</text>
    </g>
    <!-- Waist (Trouser/Shalwar) -->
    <g class="m-guide" data-guide="lower_waist">
      <line x1="124" y1="304" x2="236" y2="304" stroke-width="2"/>
      <circle cx="124" cy="304" r="3.2"/><circle cx="236" cy="304" r="3.2"/>
      <line x1="236" y1="304" x2="274" y2="314" stroke-width="1.2"/>
      <text x="277" y="317">Trouser Waist</text>
    </g>
    <!-- Shalwar length -->
    <g class="m-guide" data-guide="shalwar">
      <line x1="88" y1="290" x2="88" y2="446" stroke-width="1.8" stroke-dasharray="4 3"/>
      <circle cx="88" cy="290" r="3"/><circle cx="88" cy="446" r="3"/>
      <text x="42" y="374">Shalwar</text>
    </g>
    <!-- Pancha opening -->
    <g class="m-guide" data-guide="pancha">
      <line x1="202" y1="452" x2="248" y2="452" stroke-width="2.2"/>
      <circle cx="202" cy="452" r="3.2"/><circle cx="248" cy="452" r="3.2"/>
      <line x1="248" y1="452" x2="278" y2="452" stroke-width="1.2"/>
      <text x="282" y="455">Pancha</text>
    </g>
  </svg>

  <div class="small text-center mt-2" style="color:#9e9a8e;font-size:.73rem;">
    <i class="bi bi-lightbulb text-warning me-1"></i>Lines brighten as you enter values. Focus any input to highlight its exact placement.
  </div>
</div>
