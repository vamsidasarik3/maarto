/**
 * Maarto 3D Virtual Assistant Character Controller (Three.js r186 + VRM 1.0)
 *
 * Asset & Rig Inspection:
 *  - Automatically detects & loads VRoid Studio VRM 1.0 (or 0.x) models from vrmUrl
 *    using VRMExpressionManager visemes (aa, ih, ou, ee, oh), mood expressions
 *    (happy, sad, surprised, relaxed), blink, and humanoid bones (head/neck/spine).
 *  - When no .vrm file exists on disk (current default), renders the lightweight
 *    procedural 3D Maarto mascot faithfully matching the brand reference:
 *    glossy green helmet & torso, cream visor, dark-brown eyes with dual specular
 *    catchlights, rounded capsule eyebrows, peach blush cheeks, curved smiling mouth
 *    + articulated speaking cavity, orange headphones with green rings, articulated
 *    antenna pivot with emissive orb, and little arms with white cuffs.
 *
 * Five Smoothly Blended States (single exponential damper, zero snapping/conflicts):
 *  - idle:         Gentle floating, natural blinking (occasional double-blink), friendly smile, soft sway.
 *  - listening:    Attentive brows, slight curious head tilt, subtle green glow on halo & antenna, forward poise.
 *  - thinking:     Thoughtful asymmetric brows, upward gaze, distinct antenna sway & amber pulse, gentle ponder.
 *  - speaking:     Real speech-synced mouth (AnalyserNode FFT/RMS OR speechSynthesis onboundary — ZERO random flap),
 *                  expressive brows, subtle head nods, and soft arm gestures.
 *  - error:        Friendly concerned expression, gentle head shake, slight antenna droop, smooth recovery to idle.
 *
 * Performance:
 *  - Single persistent scene/model (never reinitialized on state transitions).
 *  - Uses performance.now() delta timing (avoids deprecated THREE.Clock warning).
 *  - Caps DPR (1.5 mobile / 2.0 desktop) with low-power GPU hint.
 *  - Pauses requestAnimationFrame when hidden or tab inactive; disposes cleanly.
 */
(function (window, document) {
    'use strict';

    const VALID_STATES = ['idle', 'connecting', 'listening', 'thinking', 'speaking', 'happy', 'sad', 'error', 'disconnected'];
    const VALID_MOODS = ['neutral', 'happy', 'sad'];

    // Framerate-independent exponential damping (smooth across 30/60/120 Hz)
    function damp(current, target, lambda, dt) {
        return current + (target - current) * (1 - Math.exp(-lambda * dt));
    }

    // Multilingual phoneme/character -> VRM viseme map (EN, HI Devanagari, TE Telugu, TA Tamil)
    function mapCharToViseme(ch) {
        const c = String(ch || '').toLowerCase();
        if (/[aāఅఆअआஅஆ]/.test(c)) return 'aa';
        if (/[iīఇఈइईஇஈy]/.test(c)) return 'ih';
        if (/[uūఉఊउऊஉஊw]/.test(c)) return 'ou';
        if (/[eēఎఏएऐஎஏ]/.test(c)) return 'ee';
        if (/[oōఒఓओऔஒஓ]/.test(c)) return 'oh';
        if (/[pbమబభపఫमबभपफமபm]/.test(c)) return 'ou';
        if (/[tdnlరలతదధనటడढणதநனரலளறழ]/.test(c)) return 'ih';
        if (/[szశషసशषसஸசஷfv]/.test(c)) return 'ee';
        return 'aa';
    }

    function detectWebGL() {
        try {
            const canvas = document.createElement('canvas');
            return Boolean(window.WebGLRenderingContext && (canvas.getContext('webgl2') || canvas.getContext('webgl')));
        } catch (_) {
            return false;
        }
    }

    function isMobileDevice() {
        return Boolean(window.matchMedia && window.matchMedia('(max-width: 767px)').matches);
    }

    class Character3DController {
        constructor(options = {}) {
            this.stageEl = options.stageEl || null;
            this.canvasWrap = options.canvasWrap || null;
            this.vrmUrl = options.vrmUrl || '';
            this.cdnBase = options.cdnBase || 'https://cdn.jsdelivr.net/npm';
            this.threeVersion = options.threeVersion || '0.186.0';
            this.threeVrmVersion = options.threeVrmVersion || '3.6.1';
            this.onStatusChange = options.onStatusChange || (() => {});

            this.state = 'idle';
            this.mood = 'neutral';
            this.visible = options.defaultVisible !== false;
            this.expanded = false;
            this.initialized = false;
            this.loading = false;
            this.failed = false;
            this.destroyed = false;
            this.prefersReduced = Boolean(
                window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches
            );

            // Three.js / VRM handles
            this.THREE = null;
            this.renderer = null;
            this.scene = null;
            this.camera = null;
            this.vrm = null;
            this.proceduralRig = null;
            this.rafId = null;
            this.lastFrameAt = 0;
            this.resizeObserver = null;

            // Animation timers & smooth state blend
            this.elapsed = 0;
            this.blinkTimer = 2.4;
            this.blinkProgress = 0;
            this.doubleBlinkQueued = false;
            this.errorShakeTimer = 0;
            this.pointerTarget = { x: 0, y: 0 };

            // Reusable color objects (zero per-frame GC allocation)
            this.tmpColorA = null;
            this.tmpColorB = null;
            this.targetHaloColor = null;
            this.targetGlowColor = null;

            // Honest lip-sync state (NEVER driven by random sine waves)
            this.mouthTarget = { aa: 0, ih: 0, ou: 0, ee: 0, oh: 0 };
            this.mouthCurrent = { aa: 0, ih: 0, ou: 0, ee: 0, oh: 0 };
            this.boundaryEnergy = 0;
            this.lastBoundaryAt = 0;
            this.speechRms = 0;
            this.speechOpen = 0;
            this.smileBlend = 1; // 1 = happy smile, 0 = open speaking mouth, -1 = concerned arc

            // Real Web Audio AnalyserNode (attached during Gemini WAV / PCM playback)
            this.analyser = null;
            this.freqData = null;
            this.timeData = null;

            // VRM capability snapshot (for external inspection/diagnostics)
            this.capabilities = {
                rigType: 'none',
                hasMorphTargets: false,
                hasVisemes: false,
                hasFacialBones: false,
                supportedVisemes: [],
            };

            this.handleVisibility = () => {
                if (document.hidden) {
                    this.stopLoop();
                } else if (this.initialized && this.visible && !this.destroyed) {
                    this.lastFrameAt = performance.now();
                    this.startLoop();
                }
            };

            this.handlePointerMove = (e) => {
                if (!this.stageEl || !this.visible) return;
                const rect = this.stageEl.getBoundingClientRect();
                if (!rect.width || !rect.height) return;
                const cx = rect.left + rect.width / 2;
                const cy = rect.top + rect.height / 2;
                this.pointerTarget.x = Math.max(-1, Math.min(1, (e.clientX - cx) / 300));
                this.pointerTarget.y = Math.max(-1, Math.min(1, -(e.clientY - cy) / 300));
            };
        }

        getCapabilities() {
            return { ...this.capabilities };
        }

        async ensureLoaded() {
            if (this.initialized || this.loading || this.failed || this.destroyed) return;
            if (!this.canvasWrap || !this.visible) return;

            if (!detectWebGL()) {
                this.failed = true;
                this.onStatusChange('fallback', 'WebGL unavailable — using 2D avatar.');
                return;
            }

            this.loading = true;
            this.onStatusChange('loading', 'Loading 3D character…');

            try {
                const threeModUrl = `${this.cdnBase}/three@${this.threeVersion}/build/three.module.js`;
                const THREE = await import(threeModUrl);
                if (this.destroyed) return;

                this.THREE = THREE;
                this.tmpColorA = new THREE.Color();
                this.tmpColorB = new THREE.Color();
                this.targetHaloColor = new THREE.Color(0xfe760e);
                this.targetGlowColor = new THREE.Color(0xfe760e);

                this.initScene(THREE);

                if (this.vrmUrl) {
                    const loadedVrm = await this.tryLoadVrm(THREE, this.vrmUrl);
                    if (!loadedVrm && !this.destroyed) {
                        this.buildProceduralMascot(THREE);
                        this.onStatusChange('ready_procedural', '3D Maarto companion active');
                    } else if (loadedVrm) {
                        this.onStatusChange('ready_vrm', 'VRM 1.0 character active');
                    }
                } else {
                    this.buildProceduralMascot(THREE);
                    this.onStatusChange('ready_procedural', '3D Maarto companion active');
                }

                this.initialized = true;
                this.loading = false;

                document.addEventListener('visibilitychange', this.handleVisibility);
                window.addEventListener('pointermove', this.handlePointerMove, { passive: true });
                if (window.ResizeObserver) {
                    this.resizeObserver = new ResizeObserver(() => this.resize());
                    this.resizeObserver.observe(this.canvasWrap);
                }

                this.resize();
                if (this.visible && !document.hidden) {
                    this.lastFrameAt = performance.now();
                    this.startLoop();
                }
            } catch (_) {
                this.loading = false;
                this.failed = true;
                this.onStatusChange('fallback', '3D character unavailable — using lightweight avatar.');
            }
        }

        initScene(THREE) {
            const width = Math.max(110, this.canvasWrap.clientWidth || 196);
            const height = Math.max(110, this.canvasWrap.clientHeight || 208);

            const renderer = new THREE.WebGLRenderer({
                alpha: true,
                antialias: true,
                powerPreference: 'low-power',
            });
            const maxDpr = isMobileDevice() ? 1.5 : 2;
            renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, maxDpr));
            renderer.setSize(width, height, false);
            renderer.outputColorSpace = THREE.SRGBColorSpace;
            renderer.toneMapping = THREE.ACESFilmicToneMapping;
            renderer.toneMappingExposure = 1.08;
            renderer.domElement.style.width = '100%';
            renderer.domElement.style.height = '100%';
            renderer.domElement.style.display = 'block';
            renderer.domElement.setAttribute('aria-hidden', 'true');

            this.canvasWrap.textContent = '';
            this.canvasWrap.appendChild(renderer.domElement);

            const scene = new THREE.Scene();
            const camera = new THREE.PerspectiveCamera(35, width / height, 0.1, 20);
            camera.position.set(0, -0.01, 3.12);
            camera.lookAt(0, -0.02, 0);

            // Clean studio 3-point lighting for glossy mascot highlights
            const hemi = new THREE.HemisphereLight(0xffffff, 0xc8f0d0, 1.4);
            scene.add(hemi);

            const key = new THREE.DirectionalLight(0xffffff, 1.85);
            key.position.set(2.0, 2.8, 3.0);
            scene.add(key);

            const fill = new THREE.DirectionalLight(0xf6fff8, 0.6);
            fill.position.set(-2.2, 0.8, 2.0);
            scene.add(fill);

            const rim = new THREE.DirectionalLight(0xfe8a2b, 0.72);
            rim.position.set(-1.6, 1.8, -2.2);
            scene.add(rim);

            this.renderer = renderer;
            this.scene = scene;
            this.camera = camera;
        }

        async tryLoadVrm(THREE, url) {
            try {
                const gltfLoaderUrl = `${this.cdnBase}/three@${this.threeVersion}/examples/jsm/loaders/GLTFLoader.js`;
                const vrmModUrl = `${this.cdnBase}/@pixiv/three-vrm@${this.threeVrmVersion}/lib/three-vrm.module.min.js`;

                const [{ GLTFLoader }, vrmMod] = await Promise.all([
                    import(gltfLoaderUrl),
                    import(vrmModUrl),
                ]);

                const loader = new GLTFLoader();
                loader.register((parser) => new vrmMod.VRMLoaderPlugin(parser));

                const gltf = await new Promise((resolve, reject) => {
                    loader.load(url, resolve, undefined, reject);
                });

                const vrm = gltf.userData.vrm;
                if (!vrm) return false;

                if (vrmMod.VRMUtils) {
                    if (vrmMod.VRMUtils.removeUnnecessaryVertices) {
                        vrmMod.VRMUtils.removeUnnecessaryVertices(gltf.scene);
                    }
                    if (vrmMod.VRMUtils.combineSkeletons) {
                        vrmMod.VRMUtils.combineSkeletons(gltf.scene);
                    }
                    if (vrmMod.VRMUtils.rotateVRM0) {
                        vrmMod.VRMUtils.rotateVRM0(vrm);
                    }
                }

                this.scene.add(vrm.scene);
                vrm.scene.updateMatrixWorld(true);

                const headNode = vrm.humanoid ? vrm.humanoid.getNormalizedBoneNode('head') : null;
                if (headNode) {
                    const headPos = new THREE.Vector3();
                    headNode.getWorldPosition(headPos);
                    this.camera.position.set(0, headPos.y + 0.02, this.expanded ? 1.05 : 0.88);
                    this.camera.lookAt(0, headPos.y - 0.04, 0);
                }

                // Record real model capabilities
                const visemes = ['aa', 'ih', 'ou', 'ee', 'oh'].filter(
                    (name) => vrm.expressionManager && vrm.expressionManager.getExpression(name)
                );
                this.capabilities = {
                    rigType: 'vrm',
                    hasMorphTargets: Boolean(vrm.expressionManager),
                    hasVisemes: visemes.length > 0,
                    hasFacialBones: Boolean(headNode),
                    supportedVisemes: visemes,
                };

                this.vrm = vrm;
                return true;
            } catch (_) {
                return false;
            }
        }

        /**
         * Upgraded glossy procedural 3D Maarto mascot matching the brand reference image.
         * Articulated pivots: root, torsoGroup, armLeft, armRight, head, antennaGroup,
         * eyeLeft/eyeRight (dual catchlights), browLeft/browRight (rounded capsules),
         * smileArc + openMouthGroup (viseme cavity), ears with green rings, halo.
         */
        buildProceduralMascot(THREE) {
            const root = new THREE.Group();
            const head = new THREE.Group();
            head.position.set(0, 0.02, 0);
            root.add(head);

            // Glossy studio materials matching reference image
            const matGreen = new THREE.MeshPhysicalMaterial({
                color: 0x0ea419,
                roughness: 0.24,
                metalness: 0.04,
                clearcoat: 0.72,
                clearcoatRoughness: 0.16,
            });
            const matGreenDeep = new THREE.MeshPhysicalMaterial({
                color: 0x0a7813,
                roughness: 0.28,
                metalness: 0.05,
                clearcoat: 0.6,
                clearcoatRoughness: 0.2,
            });
            const matOrange = new THREE.MeshPhysicalMaterial({
                color: 0xff770a,
                roughness: 0.22,
                metalness: 0.06,
                clearcoat: 0.78,
                clearcoatRoughness: 0.14,
            });
            const matBulb = new THREE.MeshPhysicalMaterial({
                color: 0xff7a0e,
                emissive: 0xfe760e,
                emissiveIntensity: 0.18,
                roughness: 0.2,
                metalness: 0.04,
                clearcoat: 0.85,
                clearcoatRoughness: 0.1,
            });
            const matVisor = new THREE.MeshPhysicalMaterial({
                color: 0xf7f9fc,
                roughness: 0.2,
                metalness: 0.02,
                clearcoat: 0.35,
                clearcoatRoughness: 0.26,
            });
            const matWhiteCuff = new THREE.MeshPhysicalMaterial({
                color: 0xf4f7f5,
                roughness: 0.32,
                metalness: 0.02,
                clearcoat: 0.3,
            });
            const matEyeDark = new THREE.MeshPhysicalMaterial({
                color: 0x24140d,
                roughness: 0.08,
                metalness: 0.05,
                clearcoat: 1.0,
                clearcoatRoughness: 0.04,
            });
            const matShine = new THREE.MeshBasicMaterial({ color: 0xffffff });
            const matCheek = new THREE.MeshBasicMaterial({
                color: 0xff9f87,
                transparent: true,
                opacity: 0.44,
            });
            const matMouthInner = new THREE.MeshBasicMaterial({ color: 0x3b150c });
            const matTongue = new THREE.MeshBasicMaterial({ color: 0xff8080 });
            const matHalo = new THREE.MeshBasicMaterial({
                color: 0xfe760e,
                transparent: true,
                opacity: 0.22,
                side: THREE.DoubleSide,
            });
            const matEarRing = new THREE.MeshBasicMaterial({
                color: 0x16b822,
                transparent: true,
                opacity: 0.9,
            });

            // 1. Glossy Green Helmet / Head Shell
            const shell = new THREE.Mesh(new THREE.SphereGeometry(0.54, 40, 34), matGreen);
            shell.scale.set(1.06, 0.96, 0.94);
            head.add(shell);

            // 2. Smooth Cream Face Visor
            const visor = new THREE.Mesh(new THREE.SphereGeometry(0.455, 36, 28), matVisor);
            visor.scale.set(1.01, 0.8, 0.56);
            visor.position.set(0, -0.02, 0.285);
            head.add(visor);

            // 3. Rounded Orange Headphones with Green Accent Rings
            const makeEar = (side) => {
                const earGroup = new THREE.Group();
                earGroup.position.set(side * 0.55, 0.0, 0.01);
                const dome = new THREE.Mesh(new THREE.SphereGeometry(0.175, 24, 20), matOrange);
                dome.scale.set(0.55, 1.04, 0.94);
                dome.position.set(side * 0.03, 0, 0);
                earGroup.add(dome);
                const ring = new THREE.Mesh(new THREE.TorusGeometry(0.145, 0.022, 12, 28), matEarRing);
                ring.rotation.y = Math.PI / 2;
                ring.position.set(side * -0.012, 0, 0);
                earGroup.add(ring);
                head.add(earGroup);
                return earGroup;
            };
            const earLeft = makeEar(-1);
            const earRight = makeEar(1);

            // 4. Articulated Antenna Pivot at top of helmet (sways/perks/droops cleanly)
            const antennaGroup = new THREE.Group();
            antennaGroup.position.set(0, 0.5, 0);
            const stem = new THREE.Mesh(new THREE.CylinderGeometry(0.024, 0.044, 0.22, 16), matGreenDeep);
            stem.position.set(0, 0.11, 0);
            antennaGroup.add(stem);
            const bulb = new THREE.Mesh(new THREE.SphereGeometry(0.088, 22, 20), matBulb);
            bulb.position.set(0, 0.255, 0);
            antennaGroup.add(bulb);
            head.add(antennaGroup);

            // 5. Expressive Dark-Brown Glossy Eyes with Dual Specular Catchlights
            const makeEye = (x) => {
                const group = new THREE.Group();
                group.position.set(x, 0.06, 0.515);
                const pupil = new THREE.Mesh(new THREE.SphereGeometry(0.072, 20, 18), matEyeDark);
                pupil.scale.set(0.94, 1.08, 0.44);
                group.add(pupil);
                const bigShine = new THREE.Mesh(new THREE.SphereGeometry(0.024, 12, 12), matShine);
                bigShine.position.set(-0.018, 0.032, 0.029);
                group.add(bigShine);
                const smallShine = new THREE.Mesh(new THREE.SphereGeometry(0.011, 10, 10), matShine);
                smallShine.position.set(0.024, -0.02, 0.03);
                group.add(smallShine);
                head.add(group);
                return group;
            };
            const eyeLeft = makeEye(-0.185);
            const eyeRight = makeEye(0.185);

            // 5b. Happy curved ^ ^ joyful eyes (shown during 'happy' reaction state)
            const makeHappyEye = (x) => {
                const arc = new THREE.Mesh(
                    new THREE.TorusGeometry(0.064, 0.015, 10, 20, Math.PI * 0.85),
                    matEyeDark
                );
                arc.rotation.z = Math.PI * 0.075;
                arc.position.set(x, 0.04, 0.528);
                arc.visible = false;
                head.add(arc);
                return arc;
            };
            const happyEyeLeft = makeHappyEye(-0.185);
            const happyEyeRight = makeHappyEye(0.185);

            // 6. Smooth Rounded Capsule Eyebrows
            const browGeo = new THREE.CapsuleGeometry(0.02, 0.095, 6, 12);
            const makeBrow = (x) => {
                const brow = new THREE.Mesh(browGeo, matGreenDeep);
                brow.rotation.z = Math.PI / 2;
                brow.position.set(x, 0.205, 0.49);
                head.add(brow);
                return brow;
            };
            const browLeft = makeBrow(-0.185);
            const browRight = makeBrow(0.185);

            // 7. Soft Peach Blush Cheeks (positioned flush outside curved visor surface)
            const cheekGeo = new THREE.CircleGeometry(0.064, 20);
            const cheekL = new THREE.Mesh(cheekGeo, matCheek);
            cheekL.position.set(-0.265, -0.055, 0.502);
            cheekL.rotation.y = -0.44;
            head.add(cheekL);
            const cheekR = new THREE.Mesh(cheekGeo, matCheek);
            cheekR.position.set(0.265, -0.055, 0.502);
            cheekR.rotation.y = 0.44;
            head.add(cheekR);

            // 8. Dual Articulated Mouth System (placed cleanly ahead of visor z_surf ≈ 0.527):
            //    a) Curved glossy orange smile arc (idle / listening / thinking / error)
            const smileArc = new THREE.Mesh(
                new THREE.TorusGeometry(0.098, 0.017, 12, 24, Math.PI * 0.72),
                matOrange
            );
            smileArc.rotation.z = Math.PI + Math.PI * 0.14;
            smileArc.position.set(0, -0.072, 0.542);
            head.add(smileArc);

            //    b) Articulated open speaking mouth cavity (viseme/amplitude driven)
            const openMouthGroup = new THREE.Group();
            openMouthGroup.position.set(0, -0.14, 0.54);
            openMouthGroup.scale.set(0.001, 0.001, 0.001);
            openMouthGroup.visible = false;

            const outerLip = new THREE.Mesh(new THREE.TorusGeometry(0.068, 0.014, 10, 24), matOrange);
            outerLip.position.z = 0.003;
            openMouthGroup.add(outerLip);
            const cavity = new THREE.Mesh(new THREE.CircleGeometry(0.064, 22), matMouthInner);
            openMouthGroup.add(cavity);
            const tongue = new THREE.Mesh(new THREE.CircleGeometry(0.034, 16, 0, Math.PI), matTongue);
            tongue.position.set(0, -0.038, 0.002);
            openMouthGroup.add(tongue);
            head.add(openMouthGroup);

            // 9. Cute Glossy Torso + Chest Inset + Articulated Arms with White Cuffs
            const torsoGroup = new THREE.Group();
            torsoGroup.position.set(0, -0.58, -0.01);
            root.add(torsoGroup);

            const bodyMesh = new THREE.Mesh(new THREE.SphereGeometry(0.305, 28, 24), matGreen);
            bodyMesh.scale.set(1.06, 0.9, 0.84);
            torsoGroup.add(bodyMesh);

            const chestPlate = new THREE.Mesh(new THREE.SphereGeometry(0.22, 22, 18), matGreenDeep);
            chestPlate.scale.set(1.0, 0.92, 0.35);
            chestPlate.position.set(0, -0.02, 0.195);
            torsoGroup.add(chestPlate);

            const makeArm = (side) => {
                const pivot = new THREE.Group();
                pivot.position.set(side * 0.28, 0.11, 0.01);
                const armMesh = new THREE.Mesh(new THREE.CapsuleGeometry(0.072, 0.16, 8, 14), matGreen);
                armMesh.position.set(side * 0.055, -0.1, 0.02);
                armMesh.rotation.z = side * 0.42;
                pivot.add(armMesh);
                const cuff = new THREE.Mesh(new THREE.CylinderGeometry(0.076, 0.076, 0.055, 16), matWhiteCuff);
                cuff.position.set(side * 0.088, -0.175, 0.025);
                cuff.rotation.z = side * 0.42;
                pivot.add(cuff);
                torsoGroup.add(pivot);
                return pivot;
            };
            const armLeft = makeArm(-1);
            const armRight = makeArm(1);

            // 10. Ground / Ambient Status Halo
            const halo = new THREE.Mesh(new THREE.RingGeometry(0.66, 0.725, 48), matHalo);
            halo.rotation.x = Math.PI / 2;
            halo.position.set(0, -0.52, 0);
            root.add(halo);

            this.scene.add(root);

            this.capabilities = {
                rigType: 'procedural_3d',
                hasMorphTargets: false,
                hasVisemes: true, // articulated mouth/lip cavity driven by FFT or boundary visemes
                hasFacialBones: true, // head, eyes, brows, antenna, arms, torso pivots
                supportedVisemes: ['aa', 'ih', 'ou', 'ee', 'oh'],
            };

            this.proceduralRig = {
                root, head, torsoGroup, antennaGroup,
                armLeft, armRight, earLeft, earRight,
                eyeLeft, eyeRight, happyEyeLeft, happyEyeRight,
                browLeft, browRight, cheekL, cheekR,
                smileArc, openMouthGroup,
                bulb, halo, matHalo, matBulb, matCheek, matEarRing,
            };
        }

        attachAudioAnalyser(audioContext, sourceNode) {
            if (!audioContext || !sourceNode) return;
            try {
                if (!this.analyser || this.analyser.context !== audioContext) {
                    this.analyser = audioContext.createAnalyser();
                    this.analyser.fftSize = 256;
                    this.analyser.smoothingTimeConstant = 0.48;
                    this.freqData = new Uint8Array(this.analyser.frequencyBinCount);
                    this.timeData = new Uint8Array(this.analyser.fftSize);
                }
                sourceNode.connect(this.analyser);
            } catch (_) {
                // Non-fatal; mouth stays honest (no random animation)
            }
        }

        detachAudioAnalyser() {
            this.analyser = null;
            this.freqData = null;
            this.timeData = null;
            this.speechRms = 0;
            this.speechOpen = 0;
            Object.keys(this.mouthTarget).forEach((k) => { this.mouthTarget[k] = 0; });
        }

        /**
         * Called strictly by genuine browser speechSynthesis onboundary events.
         */
        pulseSpeechBoundary(wordChar) {
            this.lastBoundaryAt = performance.now();
            this.boundaryEnergy = 0.9;
            const viseme = mapCharToViseme(wordChar);
            Object.keys(this.mouthTarget).forEach((k) => {
                this.mouthTarget[k] = k === viseme ? 0.85 : 0.04;
            });
        }

        setMicLevel(rms) {
            if (!this.stageEl) return;
            const norm = Math.max(0, Math.min(1, Number(rms || 0) * 6.5));
            this.stageEl.style.setProperty('--mv-mic-level', norm.toFixed(3));
        }

        setVoiceLevel(rms) {
            if (!this.stageEl) return;
            const norm = Math.max(0, Math.min(1, Number(rms || 0) * 5.2));
            this.stageEl.style.setProperty('--mv-voice-level', norm.toFixed(3));
        }

        setMood(nextMood) {
            this.mood = VALID_MOODS.includes(nextMood) ? nextMood : 'neutral';
        }

        setState(nextState) {
            const state = VALID_STATES.includes(nextState) ? nextState : 'idle';
            if (state === 'error' && this.state !== 'error') {
                this.errorShakeTimer = 0.85;
            }
            if (state === 'happy' || state === 'sad') {
                this.mood = state;
            } else if (state === 'listening' || state === 'thinking') {
                this.mood = 'neutral';
            }
            this.state = state;
            if (state !== 'speaking') {
                this.speechRms = 0;
                this.boundaryEnergy = 0;
                Object.keys(this.mouthTarget).forEach((k) => { this.mouthTarget[k] = 0; });
            }
            if (this.stageEl) {
                this.stageEl.setAttribute('data-state', state);
            }
        }

        setVisible(visible) {
            this.visible = Boolean(visible);
            if (this.stageEl) {
                this.stageEl.hidden = !this.visible;
            }
            if (!this.visible) {
                this.stopLoop();
            } else if (this.initialized) {
                this.resize();
                this.lastFrameAt = performance.now();
                this.startLoop();
            } else {
                this.ensureLoaded();
            }
        }

        setExpanded(expanded) {
            this.expanded = Boolean(expanded);
            if (this.stageEl) {
                this.stageEl.classList.toggle('is-expanded', this.expanded);
            }
            if (this.vrm && this.vrm.humanoid && this.THREE) {
                const headNode = this.vrm.humanoid.getNormalizedBoneNode('head');
                if (headNode) {
                    const headPos = new this.THREE.Vector3();
                    headNode.getWorldPosition(headPos);
                    this.camera.position.set(0, headPos.y + 0.02, this.expanded ? 0.72 : 0.88);
                }
            }
            setTimeout(() => this.resize(), 220);
        }

        resize() {
            if (!this.renderer || !this.camera || !this.canvasWrap) return;
            const w = Math.max(110, this.canvasWrap.clientWidth || 196);
            const h = Math.max(110, this.canvasWrap.clientHeight || 208);
            this.camera.aspect = w / h;
            this.camera.updateProjectionMatrix();
            this.renderer.setSize(w, h, false);
        }

        startLoop() {
            if (this.rafId !== null || this.destroyed || !this.initialized || !this.visible) return;
            this.lastFrameAt = performance.now();
            const tick = (now) => {
                if (this.destroyed || !this.visible || document.hidden) {
                    this.rafId = null;
                    return;
                }
                const dt = Math.min(0.05, Math.max(0.001, (now - this.lastFrameAt) / 1000));
                this.lastFrameAt = now;
                this.update(dt);
                this.renderer.render(this.scene, this.camera);
                this.rafId = window.requestAnimationFrame(tick);
            };
            this.rafId = window.requestAnimationFrame(tick);
        }

        stopLoop() {
            if (this.rafId !== null) {
                window.cancelAnimationFrame(this.rafId);
                this.rafId = null;
            }
        }

        update(dt) {
            this.elapsed += dt;

            // Natural blink cycle with occasional charming double-blink
            this.blinkTimer -= dt;
            if (this.blinkTimer <= 0) {
                this.blinkProgress = 1.0;
                if (this.doubleBlinkQueued) {
                    this.doubleBlinkQueued = false;
                    this.blinkTimer = 2.8 + Math.random() * 2.8;
                } else if (Math.random() < 0.22) {
                    this.doubleBlinkQueued = true;
                    this.blinkTimer = 0.24;
                } else {
                    this.blinkTimer = 2.6 + Math.random() * 3.0;
                }
            }
            if (this.blinkProgress > 0) {
                this.blinkProgress = Math.max(0, this.blinkProgress - dt * 6.4);
            }
            const blinkAmount = this.blinkProgress > 0 ? Math.sin(this.blinkProgress * Math.PI) : 0;

            // Honest lip-sync update (zero random oscillation)
            this.updateLipSync(dt);

            // Smooth viseme weights
            Object.keys(this.mouthCurrent).forEach((k) => {
                this.mouthCurrent[k] = damp(this.mouthCurrent[k], this.mouthTarget[k], 18, dt);
            });

            if (this.errorShakeTimer > 0) {
                this.errorShakeTimer = Math.max(0, this.errorShakeTimer - dt);
            }

            if (this.vrm) {
                this.updateVrm(dt, blinkAmount);
            } else if (this.proceduralRig) {
                this.updateProcedural(dt, blinkAmount);
            }
        }

        updateLipSync(dt) {
            if (this.state !== 'speaking') {
                this.speechRms = damp(this.speechRms, 0, 14, dt);
                this.boundaryEnergy = 0;
                Object.keys(this.mouthTarget).forEach((k) => { this.mouthTarget[k] = 0; });
                return;
            }

            // 1. Primary: Real Web Audio AnalyserNode FFT + RMS amplitude (Gemini TTS WAV)
            if (this.analyser && this.freqData && this.timeData) {
                this.analyser.getByteTimeDomainData(this.timeData);
                let sumSq = 0;
                for (let i = 0; i < this.timeData.length; i++) {
                    const v = (this.timeData[i] - 128) / 128;
                    sumSq += v * v;
                }
                const rms = Math.sqrt(sumSq / this.timeData.length);
                this.speechRms = damp(this.speechRms, rms, 20, dt);

                // Quiet gaps between words close the mouth smoothly
                if (this.speechRms < 0.015) {
                    Object.keys(this.mouthTarget).forEach((k) => { this.mouthTarget[k] = 0; });
                    return;
                }

                this.analyser.getByteFrequencyData(this.freqData);
                const len = this.freqData.length;
                const avgBand = (startPct, endPct) => {
                    const s = Math.floor(len * startPct);
                    const e = Math.max(s + 1, Math.floor(len * endPct));
                    let sum = 0;
                    for (let i = s; i < e; i++) sum += this.freqData[i];
                    return sum / ((e - s) * 255);
                };

                const low = avgBand(0.02, 0.14);
                const mid = avgBand(0.14, 0.36);
                const high = avgBand(0.36, 0.62);
                const amp = Math.min(1, this.speechRms * 5.2);

                this.mouthTarget.aa = Math.min(1, low * 2.1 * amp);
                this.mouthTarget.oh = Math.min(1, low * 1.15 * Math.max(0.2, 1 - high) * amp);
                this.mouthTarget.ee = Math.min(1, mid * 1.9 * amp);
                this.mouthTarget.ih = Math.min(1, high * 2.1 * amp);
                this.mouthTarget.ou = Math.min(1, (low * 0.5 + mid * 0.35) * amp);
                return;
            }

            // 2. Secondary: Real speechSynthesis onboundary word/char timing decay
            const msSinceBoundary = performance.now() - this.lastBoundaryAt;
            if (msSinceBoundary < 240 && this.boundaryEnergy > 0.02) {
                this.boundaryEnergy = Math.max(0, this.boundaryEnergy - dt * 3.8);
                this.speechRms = damp(this.speechRms, this.boundaryEnergy * 0.18, 18, dt);
                return;
            }

            // No live audio analyser or boundary pulse -> close mouth cleanly (never fake randomly)
            this.boundaryEnergy = 0;
            this.speechRms = damp(this.speechRms, 0, 12, dt);
            Object.keys(this.mouthTarget).forEach((k) => { this.mouthTarget[k] = 0; });
        }

        updateVrm(dt, blinkAmount) {
            const vrm = this.vrm;
            const t = this.elapsed;

            if (vrm.expressionManager) {
                vrm.expressionManager.setValue('blink', blinkAmount);
                ['aa', 'ih', 'ou', 'ee', 'oh'].forEach((viseme) => {
                    vrm.expressionManager.setValue(viseme, this.mouthCurrent[viseme]);
                });
                vrm.expressionManager.setValue('happy', (this.state === 'happy' || (this.state === 'speaking' && this.mood === 'happy')) ? 0.85 : (this.state === 'speaking' ? 0.24 : (this.state === 'listening' ? 0.22 : (this.state === 'idle' ? 0.12 : 0))));
                vrm.expressionManager.setValue('sad', (this.state === 'sad' || (this.state === 'speaking' && this.mood === 'sad')) ? 0.82 : (this.state === 'error' ? 0.42 : 0));
                vrm.expressionManager.setValue('surprised', this.state === 'listening' ? 0.12 : 0);
                vrm.expressionManager.setValue('relaxed', this.state === 'disconnected' ? 0.55 : 0);
            }

            if (vrm.humanoid && !this.prefersReduced) {
                const head = vrm.humanoid.getNormalizedBoneNode('head');
                if (head) {
                    let targetX = this.pointerTarget.y * 0.12 + Math.sin(t * 0.9) * 0.025;
                    let targetY = this.pointerTarget.x * 0.18 + Math.sin(t * 0.65) * 0.038;
                    let targetZ = Math.sin(t * 0.5) * 0.02;

                    if (this.state === 'connecting') {
                haloHex = 0x0ea5e9;
                haloOpacity = 0.34 + Math.sin(t * 4.5) * 0.12;
                bulbHex = 0x38bdf8;
                bulbEmissive = 0.6 + Math.sin(t * 5.5) * 0.25;
                browY = 0.218;
                browTiltL = 0.08;
                browTiltR = -0.08;
                gazeY = 0.048;
                antRotZ = Math.sin(t * 5.0) * 0.14;
                headTargetX = -0.14;
                headTargetY = Math.sin(t * 1.4) * 0.06;
                floatAmp = 0.032;
                floatFreq = 2.6;
                smileTarget = 0.5;
            } else if (this.state === 'listening') {
                        targetX = 0.08 + Math.sin(t * 1.9) * 0.02;
                        targetZ = -0.07;
                    } else if (this.state === 'thinking') {
                        targetX = -0.11 + Math.sin(t * 1.2) * 0.02;
                        targetY = 0.15 + Math.sin(t * 0.9) * 0.04;
                        targetZ = 0.11;
                    } else if (this.state === 'speaking') {
                        const nod = this.speechRms > 0.02 ? Math.sin(t * 4.8) * 0.055 : Math.sin(t * 1.8) * 0.025;
                        targetX = nod;
                        targetY = Math.sin(t * 1.7) * 0.065;
                    } else if (this.state === 'error') {
                        targetX = 0.06;
                        targetY = this.errorShakeTimer > 0 ? Math.sin(t * 18) * 0.15 * (this.errorShakeTimer / 0.85) : 0;
                        targetZ = -0.04;
                    } else if (this.state === 'disconnected') {
                        targetX = 0.14;
                    }

                    head.rotation.x = damp(head.rotation.x, targetX, 6.5, dt);
                    head.rotation.y = damp(head.rotation.y, targetY, 6.5, dt);
                    head.rotation.z = damp(head.rotation.z, targetZ, 6.5, dt);
                }
            }

            if (typeof vrm.update === 'function') {
                vrm.update(dt);
            }
        }

        updateProcedural(dt, blinkAmount) {
            const rig = this.proceduralRig;
            const t = this.elapsed;

            // 1. State target parameters (all smoothly damped — zero animation conflicts)
            let haloHex = 0xfe760e;
            let haloOpacity = 0.22;
            let bulbHex = 0xff7a0e;
            let bulbEmissive = 0.18;
            let earOpacity = 0.85;
            let cheekOpacity = 0.44;

            let browY = 0.205;
            let browTiltL = 0.04;
            let browTiltR = -0.04;
            let gazeX = this.pointerTarget.x * 0.024;
            let gazeY = this.pointerTarget.y * 0.02;
            let eyeScaleBoost = 1.0;

            let antRotZ = Math.sin(t * 1.1) * 0.035;
            let antRotX = Math.sin(t * 0.8) * 0.02;

            let headTargetX = this.pointerTarget.y * 0.09 + Math.sin(t * 0.9) * 0.025;
            let headTargetY = this.pointerTarget.x * 0.16 + Math.sin(t * 0.65) * 0.045;
            let headTargetZ = Math.sin(t * 0.5) * 0.022;

            let floatAmp = 0.03;
            let floatFreq = 1.9;
            let bodyLeanX = 0.0;
            let armLRotZ = Math.sin(t * 1.6) * 0.05;
            let armRRotZ = -Math.sin(t * 1.6) * 0.05;
            let smileTarget = 1; // 1 = happy smile, -1 = concerned arc

            // Compute mouth openness strictly from real viseme weights
            const openAmt = Math.min(1,
                this.mouthCurrent.aa * 1.05
                + this.mouthCurrent.oh * 0.78
                + this.mouthCurrent.ee * 0.65
                + this.mouthCurrent.ih * 0.52
                + this.mouthCurrent.ou * 0.55
            );
            const roundAmt = Math.min(1, this.mouthCurrent.oh * 0.9 + this.mouthCurrent.ou * 0.85);

            if (this.state === 'connecting') {
                haloHex = 0x0ea5e9;
                haloOpacity = 0.34 + Math.sin(t * 4.5) * 0.12;
                bulbHex = 0x38bdf8;
                bulbEmissive = 0.6 + Math.sin(t * 5.5) * 0.25;
                browY = 0.218;
                browTiltL = 0.08;
                browTiltR = -0.08;
                gazeY = 0.048;
                antRotZ = Math.sin(t * 5.0) * 0.14;
                headTargetX = -0.14;
                headTargetY = Math.sin(t * 1.4) * 0.06;
                floatAmp = 0.032;
                floatFreq = 2.6;
                smileTarget = 0.5;
            } else if (this.state === 'listening') {
                haloHex = 0x0ea419;
                haloOpacity = 0.38 + Math.sin(t * 4.5) * 0.1;
                bulbHex = 0x22c55e;
                bulbEmissive = 0.55 + Math.sin(t * 4.5) * 0.2;
                earOpacity = 1.0;
                browY = 0.228;
                browTiltL = 0.12;
                browTiltR = -0.12;
                eyeScaleBoost = 1.06;
                antRotZ = -0.06 + Math.sin(t * 3.0) * 0.04;
                antRotX = -0.08;
                headTargetX = 0.075 + Math.sin(t * 1.6) * 0.02;
                headTargetY = this.pointerTarget.x * 0.1;
                headTargetZ = -0.08;
                bodyLeanX = 0.06;
                armLRotZ = -0.16 + Math.sin(t * 2.2) * 0.04;
                armRRotZ = 0.16 - Math.sin(t * 2.2) * 0.04;
                floatAmp = 0.036;
                floatFreq = 2.2;
                smileTarget = 0.9;
            } else if (this.state === 'thinking') {
                haloHex = 0xf59e0b;
                haloOpacity = 0.3 + Math.sin(t * 3.2) * 0.1;
                bulbHex = 0xfbbf24;
                bulbEmissive = 0.65 + Math.sin(t * 6.0) * 0.28;
                browY = 0.215;
                browTiltL = 0.24;
                browTiltR = -0.02;
                gazeX = 0.04 + Math.sin(t * 1.1) * 0.01;
                gazeY = 0.042;
                antRotZ = Math.sin(t * 4.2) * 0.19;
                antRotX = Math.cos(t * 2.8) * 0.11;
                headTargetX = -0.09 + Math.sin(t * 1.2) * 0.025;
                headTargetY = 0.14 + Math.sin(t * 0.9) * 0.04;
                headTargetZ = 0.11;
                bodyLeanX = -0.04;
                armLRotZ = 0.1 + Math.sin(t * 1.5) * 0.05;
                armRRotZ = -0.22 + Math.sin(t * 1.8) * 0.05;
                floatAmp = 0.028;
                floatFreq = 1.6;
                smileTarget = 0.35;
            } else if (this.state === 'speaking') {
                const isSad = this.mood === 'sad';
                const isHappy = this.mood === 'happy';
                haloHex = isSad ? 0x60a5fa : (isHappy ? 0x22c55e : 0x0ea419);
                haloOpacity = 0.34 + openAmt * 0.18;
                bulbHex = isSad ? 0x60a5fa : (isHappy ? 0xfacc15 : 0xff8a1f);
                bulbEmissive = 0.32 + openAmt * 0.55;
                cheekOpacity = isHappy ? 0.62 : (isSad ? 0.28 : 0.52);
                browY = isSad ? 0.2 : (0.212 + openAmt * 0.022);
                browTiltL = isSad ? 0.2 : (0.08 + openAmt * 0.06);
                browTiltR = isSad ? -0.2 : (-0.08 - openAmt * 0.06);
                antRotZ = isSad ? 0.14 : Math.sin(t * 3.4) * (0.04 + openAmt * 0.08);
                headTargetX = isSad ? 0.06 : Math.sin(t * 4.6) * (0.025 + openAmt * 0.045);
                headTargetY = Math.sin(t * 1.8) * 0.075;
                headTargetZ = isSad ? -0.05 : Math.sin(t * 2.3) * 0.035;
                armLRotZ = isSad ? 0.08 : (-0.1 - Math.sin(t * 4.0) * (0.06 + openAmt * 0.1));
                armRRotZ = isSad ? -0.08 : (0.1 + Math.sin(t * 4.0) * (0.06 + openAmt * 0.1));
                floatAmp = isSad ? 0.018 : 0.04;
                floatFreq = isSad ? 1.5 : 2.4;
                smileTarget = isSad ? -0.85 : 1;
            } else if (this.state === 'happy') {
                haloHex = 0xfacc15;
                haloOpacity = 0.44 + Math.sin(t * 5.0) * 0.12;
                bulbHex = 0xfde047;
                bulbEmissive = 0.78 + Math.sin(t * 6.0) * 0.2;
                cheekOpacity = 0.68;
                browY = 0.232;
                browTiltL = 0.12;
                browTiltR = -0.12;
                antRotZ = Math.sin(t * 6.5) * 0.12;
                headTargetX = -0.04 + Math.sin(t * 5.0) * 0.04;
                headTargetY = Math.sin(t * 2.6) * 0.06;
                headTargetZ = Math.sin(t * 4.5) * 0.05;
                armLRotZ = -0.58 + Math.sin(t * 6.0) * 0.12;
                armRRotZ = 0.58 - Math.sin(t * 6.0) * 0.12;
                floatAmp = 0.065;
                floatFreq = 5.0;
                smileTarget = 1.25;
            } else if (this.state === 'sad') {
                haloHex = 0x60a5fa;
                haloOpacity = 0.34 + Math.sin(t * 2.2) * 0.06;
                bulbHex = 0x93c5fd;
                bulbEmissive = 0.22;
                earOpacity = 0.62;
                cheekOpacity = 0.22;
                browY = 0.206;
                browTiltL = 0.28;
                browTiltR = -0.28;
                gazeY = -0.025;
                eyeScaleBoost = 0.92;
                antRotZ = 0.22;
                antRotX = 0.2;
                headTargetX = 0.13 + Math.sin(t * 1.4) * 0.02;
                headTargetY = Math.sin(t * 0.9) * 0.03;
                headTargetZ = -0.07;
                bodyLeanX = -0.05;
                armLRotZ = 0.14;
                armRRotZ = -0.14;
                floatAmp = 0.014;
                floatFreq = 1.2;
                smileTarget = -1.0;
            } else if (this.state === 'error') {
                haloHex = 0xe85d4a;
                haloOpacity = 0.34;
                bulbHex = 0xf87171;
                bulbEmissive = 0.45;
                cheekOpacity = 0.28;
                browY = 0.205;
                browTiltL = 0.22;
                browTiltR = -0.22;
                eyeScaleBoost = 0.94;
                antRotZ = 0.16;
                antRotX = 0.18;
                headTargetX = 0.06;
                headTargetY = this.errorShakeTimer > 0
                    ? Math.sin(t * 16) * 0.16 * (this.errorShakeTimer / 0.85)
                    : 0;
                headTargetZ = -0.06;
                armLRotZ = 0.08;
                armRRotZ = -0.08;
                floatAmp = 0.015;
                floatFreq = 1.4;
                smileTarget = -0.9;
            } else if (this.state === 'disconnected') {
                haloHex = 0x9ca3af;
                haloOpacity = 0.14;
                bulbEmissive = 0.04;
                browY = 0.182;
                antRotX = 0.2;
                headTargetX = 0.14;
                floatAmp = 0.012;
                floatFreq = 1.0;
                smileTarget = 0.2;
            }

            // 2. Smooth Color & Emissive Interpolation
            this.targetHaloColor.setHex(haloHex);
            this.targetGlowColor.setHex(bulbHex);
            rig.matHalo.color.lerp(this.targetHaloColor, 1 - Math.exp(-5 * dt));
            rig.matHalo.opacity = damp(rig.matHalo.opacity, haloOpacity, 6, dt);
            rig.matBulb.emissive.lerp(this.targetGlowColor, 1 - Math.exp(-6 * dt));
            rig.matBulb.emissiveIntensity = damp(rig.matBulb.emissiveIntensity, bulbEmissive, 8, dt);
            rig.matCheek.opacity = damp(rig.matCheek.opacity, cheekOpacity, 6, dt);
            rig.matEarRing.opacity = damp(rig.matEarRing.opacity, earOpacity, 6, dt);

            // 3. Eyes: Joyful ^ ^ arcs on HAPPY, otherwise Blinking + Gaze + Expressive Scale
            const showHappyEyes = this.state === 'happy';
            rig.eyeLeft.visible = !showHappyEyes;
            rig.eyeRight.visible = !showHappyEyes;
            rig.happyEyeLeft.visible = showHappyEyes;
            rig.happyEyeRight.visible = showHappyEyes;
            const eyeScaleY = Math.max(0.08, (1 - blinkAmount * 0.94) * eyeScaleBoost);
            rig.eyeLeft.scale.y = damp(rig.eyeLeft.scale.y, eyeScaleY, 22, dt);
            rig.eyeRight.scale.y = damp(rig.eyeRight.scale.y, eyeScaleY, 22, dt);
            rig.eyeLeft.position.x = damp(rig.eyeLeft.position.x, -0.185 + gazeX, 10, dt);
            rig.eyeRight.position.x = damp(rig.eyeRight.position.x, 0.185 + gazeX, 10, dt);
            rig.eyeLeft.position.y = damp(rig.eyeLeft.position.y, 0.06 + gazeY, 10, dt);
            rig.eyeRight.position.y = damp(rig.eyeRight.position.y, 0.06 + gazeY, 10, dt);

            // 4. Rounded Eyebrows
            rig.browLeft.position.y = damp(rig.browLeft.position.y, browY, 8, dt);
            rig.browRight.position.y = damp(rig.browRight.position.y, browY, 8, dt);
            rig.browLeft.rotation.z = damp(rig.browLeft.rotation.z, Math.PI / 2 + browTiltL, 9, dt);
            rig.browRight.rotation.z = damp(rig.browRight.rotation.z, Math.PI / 2 + browTiltR, 9, dt);

            // 5. Articulated Dual Mouth (smile arc <-> open viseme cavity)
            this.smileBlend = damp(this.smileBlend, smileTarget, 8, dt);
            const showOpenMouth = openAmt > 0.08 && this.state === 'speaking';
            if (showOpenMouth) {
                rig.openMouthGroup.visible = true;
                const widthScale = Math.max(0.68, 1.08 - roundAmt * 0.42 + this.mouthCurrent.ee * 0.25);
                const heightScale = Math.max(0.28, 0.35 + openAmt * 0.92);
                rig.openMouthGroup.scale.x = damp(rig.openMouthGroup.scale.x, widthScale, 20, dt);
                rig.openMouthGroup.scale.y = damp(rig.openMouthGroup.scale.y, heightScale, 20, dt);
                rig.openMouthGroup.scale.z = damp(rig.openMouthGroup.scale.z, 1, 20, dt);
                rig.smileArc.visible = false;
            } else {
                rig.openMouthGroup.scale.x = damp(rig.openMouthGroup.scale.x, 0.001, 22, dt);
                rig.openMouthGroup.scale.y = damp(rig.openMouthGroup.scale.y, 0.001, 22, dt);
                if (rig.openMouthGroup.scale.y < 0.04) {
                    rig.openMouthGroup.visible = false;
                    rig.smileArc.visible = true;
                }
                // Flip arc smoothly into a gentle friendly concerned curve on ERROR (kept in front of visor)
                const arcTargetRotX = this.smileBlend < 0 ? Math.PI : 0;
                const arcTargetY = this.smileBlend < 0 ? -0.225 : -0.072;
                const arcScaleY = Math.max(0.45, Math.abs(this.smileBlend));
                rig.smileArc.rotation.x = damp(rig.smileArc.rotation.x, arcTargetRotX, 10, dt);
                rig.smileArc.position.y = damp(rig.smileArc.position.y, arcTargetY, 10, dt);
                rig.smileArc.position.z = 0.542;
                rig.smileArc.scale.y = damp(rig.smileArc.scale.y, arcScaleY, 10, dt);
            }

            // 6. Motion & Articulated Body (respects prefers-reduced-motion)
            if (!this.prefersReduced) {
                rig.root.position.y = damp(rig.root.position.y, Math.sin(t * floatFreq) * floatAmp, 6, dt);
                rig.torsoGroup.rotation.x = damp(rig.torsoGroup.rotation.x, bodyLeanX, 6, dt);
                const breath = 1 + Math.sin(t * 2.0) * 0.018;
                rig.torsoGroup.scale.set(breath, 1 / Math.sqrt(breath), breath);

                rig.antennaGroup.rotation.z = damp(rig.antennaGroup.rotation.z, antRotZ, 9, dt);
                rig.antennaGroup.rotation.x = damp(rig.antennaGroup.rotation.x, antRotX, 9, dt);

                rig.head.rotation.x = damp(rig.head.rotation.x, headTargetX, 7, dt);
                rig.head.rotation.y = damp(rig.head.rotation.y, headTargetY, 7, dt);
                rig.head.rotation.z = damp(rig.head.rotation.z, headTargetZ, 7, dt);

                rig.armLeft.rotation.z = damp(rig.armLeft.rotation.z, armLRotZ, 7, dt);
                rig.armRight.rotation.z = damp(rig.armRight.rotation.z, armRRotZ, 7, dt);

                const haloScale = this.state === 'listening'
                    ? 1 + Math.sin(t * 4.5) * 0.07
                    : (this.state === 'speaking' ? 1 + openAmt * 0.1 : 1);
                const nextScale = damp(rig.halo.scale.x, haloScale, 8, dt);
                rig.halo.scale.set(nextScale, nextScale, 1);
            }
        }

        dispose() {
            this.destroyed = true;
            this.stopLoop();
            this.detachAudioAnalyser();
            document.removeEventListener('visibilitychange', this.handleVisibility);
            window.removeEventListener('pointermove', this.handlePointerMove);
            if (this.resizeObserver) {
                this.resizeObserver.disconnect();
                this.resizeObserver = null;
            }
            if (this.scene) {
                this.scene.traverse((obj) => {
                    if (obj.geometry && typeof obj.geometry.dispose === 'function') {
                        obj.geometry.dispose();
                    }
                    if (obj.material) {
                        const mats = Array.isArray(obj.material) ? obj.material : [obj.material];
                        mats.forEach((m) => m && typeof m.dispose === 'function' && m.dispose());
                    }
                });
            }
            if (this.renderer) {
                this.renderer.dispose();
                this.renderer = null;
            }
            this.vrm = null;
            this.proceduralRig = null;
            this.scene = null;
            this.camera = null;
        }
    }

    window.MaartoVoice = window.MaartoVoice || {};
    window.MaartoVoice.Character3DController = Character3DController;
})(window, document);
