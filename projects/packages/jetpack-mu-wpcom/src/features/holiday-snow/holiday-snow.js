/**
 * Holiday Snow: snow on a canvas that the pointer can stir, and that drifts along the bottom
 * of the screen.
 *
 * Runs only once the host element has the `is-interactive` class; until then the CSS snow in
 * holiday-snow.scss shows as the fallback.
 */
( function () {
	const host = document.getElementById( 'jetpack-holiday-snow' );
	if (
		! host ||
		! host.classList.contains( 'is-interactive' ) ||
		window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches
	) {
		return;
	}

	const canvas = document.createElement( 'canvas' );
	const ctx = canvas.getContext( '2d' );
	if ( ! ctx ) {
		host.classList.remove( 'is-interactive' );
		return;
	}
	host.appendChild( canvas );

	const TAU = Math.PI * 2;

	// Multipliers from the jetpack_holiday_snow_tuning filter; 1 leaves the values below as they are.
	const tuning = Object.assign(
		{ flakes: 1, drift_depth: 1, drift_speed: 1, turbulence: 1 },
		JSON.parse( host.dataset.tuning || '{}' )
	);

	// Pacing. Drawing is nearly all of the cost, so frames are drawn no more often than the scene needs.
	const FRAME_MS = 12; // Shortest gap between frames: 60 a second on a 120Hz display, not 120.
	const CALM_MS = 26; // The same while snow is only falling: about 30 a second.
	const LIVELY_MS = 3000; // How long after the pointer last moved the scene stays at the full rate.

	// Flakes.
	const FLAKE_AREA = 5000; // One flake per this many square pixels of viewport.
	const MAX_FLAKES = 400;
	const LAND_DEPTH = 0.3; // Flakes nearer than this settle; the rest pass behind the drift.

	// Wind stirred by the pointer.
	const CELL = 32; // Wind grid spacing, px.
	const STIR_RADIUS = 70; // Size of the eddies the pointer leaves, px.
	const STIR_MAX = 2500; // Pointer speed cap, px/s.
	const WIND_MAX = 1400; // Stirred air speed cap, px/s.
	const WIND_DECAY = 0.9; // How fast stirred air settles, 1/s.
	const WIND_REST = 6; // Seconds after the last stir before the grid is skipped.

	// Drift.
	const COL = 3; // Drift column width, px.
	const GROWTH = 5; // Drift columns-px a settling flake adds, per px of its radius.
	const SLOPE = 0.8; // Steepest drift surface, rise over run.
	const SPREAD = [ 0.03, 0.07, 0.12, 0.18, 0.2, 0.18, 0.12, 0.07, 0.03 ]; // How a settling flake spreads over columns.
	const KICK_RADIUS = 48; // How close the pointer must pass to disturb the drift, px.
	const PUFF_AREA = 9; // Drift area one kicked-up flake carries, px².
	const MAX_PUFFS = 250;

	// The existing Snow Speed setting: seconds for a near flake to fall 600px.
	const fallSeconds =
		parseFloat( getComputedStyle( host ).getPropertyValue( '--jetpack-holiday-snow-speed' ) ) || 9;
	const baseFall = 600 / fallSeconds;

	let width = 0;
	let height = 0;
	let dpr = 1;
	let time = 0;
	let last = 0;
	let scanned = 0;

	const flakes = [];
	let puffs = 0;
	let puffDebt = 0;

	let gridW = 0;
	let gridH = 0;
	let windU = new Float32Array( 0 );
	let windV = new Float32Array( 0 );
	let nextU = new Float32Array( 0 );
	let nextV = new Float32Array( 0 );
	let windAge = Infinity;

	let cols = 0;
	let drift = new Float32Array( 0 ); // Snow depth per column.
	let cap = new Float32Array( 0 ); // Deepest the drift gets per column.
	let lift = new Float32Array( 0 ); // Height of the ground above the viewport bottom per column.
	let nextLift = new Float32Array( 0 );
	let maxDrift = 0;

	let gust = null;
	let gustIn = 4 + Math.random() * 8;

	const pointer = { x: 0, y: 0, lastX: 0, lastY: 0, at: -Infinity, moved: false, fresh: true };

	const crisp = makeSprite( [
		[ 0, 'rgba(255,255,255,1)' ],
		[ 0.5, 'rgba(255,255,255,0.95)' ],
		[ 0.75, 'rgba(200,214,232,0.4)' ],
		[ 1, 'rgba(200,214,232,0)' ],
	] );
	const soft = makeSprite( [
		[ 0, 'rgba(255,255,255,0.9)' ],
		[ 0.3, 'rgba(255,255,255,0.6)' ],
		[ 1, 'rgba(215,225,240,0)' ],
	] );

	/**
	 * Pre-render a flake so each frame only has to blit it.
	 *
	 * @param {Array} stops - Radial gradient stops, centre to edge.
	 * @return {HTMLCanvasElement} The sprite.
	 */
	function makeSprite( stops ) {
		const sprite = document.createElement( 'canvas' );
		sprite.width = sprite.height = 32;
		const c = sprite.getContext( '2d' );
		const gradient = c.createRadialGradient( 16, 16, 0, 16, 16, 16 );
		stops.forEach( ( [ at, color ] ) => gradient.addColorStop( at, color ) );
		c.fillStyle = gradient;
		c.fillRect( 0, 0, 32, 32 );
		return sprite;
	}

	/**
	 * Give a flake new random traits and put it in the sky.
	 *
	 * @param {object}  f        - The flake.
	 * @param {boolean} anywhere - Place it anywhere on screen rather than above the top edge.
	 */
	function spawn( f, anywhere ) {
		const z = Math.pow( Math.random(), 1.5 ); // Depth: 0 far, 1 near. Most flakes are far.
		f.z = z;
		f.r = 0.6 + 2.2 * z + ( Math.random() < 0.06 ? 1.5 * Math.random() : 0 );
		f.x = -20 + Math.random() * ( width + 40 );
		f.y = anywhere ? Math.random() * height : -10 - Math.random() * 60;
		f.fall = baseFall * ( 0.35 + 0.65 * z ) * ( 0.8 + 0.4 * Math.random() );
		f.vx = 0;
		f.vy = f.fall;
		f.drag = 2.5 + 2.5 * ( 1 - z ) + Math.random(); // How quickly it takes up the air's speed, 1/s.
		f.sway = ( 6 + 22 * z ) * Math.random(); // Side-to-side flutter, px/s.
		f.swayRate = 0.5 + 1.5 * Math.random();
		f.phase = Math.random() * TAU;
		f.spin = Math.random() * TAU; // Tumbling, seen as a faint glint.
		f.spinRate = 1 + 3 * Math.random();
		f.alpha = 0.35 + 0.65 * z;
		f.puff = false;
	}

	/**
	 * Throw a flake up out of the drift.
	 *
	 * @param {number} x    - Start position.
	 * @param {number} y    - Start position.
	 * @param {number} vx   - Start velocity, px/s.
	 * @param {number} vy   - Start velocity, px/s.
	 * @param {number} area - Area of drift it carries, and puts back where it lands, px².
	 */
	function launch( x, y, vx, vy, area ) {
		const f = {};
		spawn( f, false );
		f.z = 0.5 + 0.5 * Math.random();
		f.r = 0.8 + 1.6 * Math.random();
		f.alpha = 0.35 + 0.65 * f.z;
		f.x = x;
		f.y = y;
		f.vx = vx;
		f.vy = vy;
		f.fall *= 2.2; // Clumps, not single crystals: they come back down quickly.
		f.area = area;
		f.puff = true;
		flakes.push( f );
		puffs++;
	}

	/**
	 * Add a landed flake to the drift.
	 *
	 * @param {object} f - The flake.
	 * @param {number} c - The column it landed on.
	 */
	function settle( f, c ) {
		// Kicked-up flakes put back what they took; fresh snow slows as the drift fills.
		const amount = f.puff
			? f.area / COL
			: f.r * GROWTH * tuning.drift_speed * Math.max( 0, 1 - drift[ c ] / cap[ c ] );
		for ( let k = 0; k < SPREAD.length; k++ ) {
			const j = c + k - ( SPREAD.length - 1 ) / 2;
			if ( j >= 0 && j < cols && lift[ j ] === lift[ c ] ) {
				drift[ j ] = Math.min( cap[ j ], drift[ j ] + amount * SPREAD[ k ] );
			}
		}
	}

	/**
	 * Let the drift slump where it is too steep, and soften its surface.
	 *
	 * @param {number} dt - Seconds since the last frame.
	 */
	function slump( dt ) {
		const limit = SLOPE * COL;
		const smooth = Math.min( 0.25, dt * 0.5 );
		for ( let i = 0; i < cols - 1; i++ ) {
			if ( lift[ i ] !== lift[ i + 1 ] ) {
				continue;
			}
			const d = drift[ i ] - drift[ i + 1 ];
			let move = d * smooth;
			if ( d > limit ) {
				move += ( d - limit ) * 0.3;
			} else if ( d < -limit ) {
				move += ( d + limit ) * 0.3;
			}
			drift[ i ] -= move;
			drift[ i + 1 ] += move;
		}
	}

	/**
	 * Find elements fixed to the bottom of the viewport; the drift sits on top of them.
	 * When the ground under a column moves, its snow falls or is covered.
	 */
	function scanGround() {
		if ( ! maxDrift ) {
			return;
		}
		nextLift.fill( 0 );
		const seen = new Set();
		for ( let x = 2; x < width; x += 16 ) {
			for (
				let el = document.elementFromPoint( x, height - 2 );
				el && el !== document.documentElement && ! seen.has( el );
				el = el.parentElement
			) {
				seen.add( el );
				if ( getComputedStyle( el ).position !== 'fixed' ) {
					continue;
				}
				const rect = el.getBoundingClientRect();
				// Flush with the bottom, and a bar rather than an overlay.
				if ( rect.bottom >= height - 1 && rect.height >= 8 && rect.height <= height * 0.4 ) {
					const from = Math.max( 0, Math.floor( rect.left / COL ) );
					const to = Math.min( cols - 1, Math.ceil( rect.right / COL ) - 1 );
					for ( let c = from; c <= to; c++ ) {
						nextLift[ c ] = Math.max( nextLift[ c ], height - rect.top );
					}
				}
				break;
			}
		}

		// Snow on ground that has dropped away falls. Share the flakes out, so a wide bar sheds along its whole length.
		let falling = 0;
		for ( let c = 0; c < cols; c++ ) {
			if ( nextLift[ c ] < lift[ c ] - 0.5 ) {
				falling += drift[ c ] * COL;
			}
		}
		const each = Math.max( PUFF_AREA, falling / Math.max( 1, MAX_PUFFS - puffs ) );
		let owed = 0;
		for ( let c = 0; c < cols; c++ ) {
			if ( Math.abs( nextLift[ c ] - lift[ c ] ) <= 0.5 ) {
				continue;
			}
			if ( nextLift[ c ] < lift[ c ] ) {
				owed += ( drift[ c ] * COL ) / each;
				for ( ; owed >= 1 && puffs < MAX_PUFFS; owed-- ) {
					launch(
						( c + Math.random() ) * COL,
						height - lift[ c ] - Math.random() * drift[ c ],
						( Math.random() - 0.5 ) * 40,
						Math.random() * 30,
						each
					);
				}
			}
			drift[ c ] = 0;
			lift[ c ] = nextLift[ c ];
		}
	}

	/**
	 * Push the air around the pointer along its path. The pattern is a vortex pair:
	 * air follows the pointer down the middle and curls back along both sides.
	 *
	 * @param {number} mx   - Pointer velocity, px/s.
	 * @param {number} my   - Pointer velocity, px/s.
	 * @param {number} dist - Distance the pointer moved this frame, px.
	 */
	function stir( mx, my, dist ) {
		// Weight by distance covered, so a pass leaves air moving at about the pointer's speed.
		const weight = Math.min( 1, dist / ( 1.5 * STIR_RADIUS ) ) * tuning.turbulence;
		const reach = 3 * STIR_RADIUS;
		const r2 = STIR_RADIUS * STIR_RADIUS;
		const windMax = WIND_MAX * Math.max( 1, tuning.turbulence );
		const i0 = Math.max( 1, Math.floor( ( pointer.x - reach ) / CELL ) );
		const i1 = Math.min( gridW - 2, Math.ceil( ( pointer.x + reach ) / CELL ) );
		const j0 = Math.max( 1, Math.floor( ( pointer.y - reach ) / CELL ) );
		const j1 = Math.min( gridH - 2, Math.ceil( ( pointer.y + reach ) / CELL ) );
		for ( let j = j0; j <= j1; j++ ) {
			for ( let i = i0; i <= i1; i++ ) {
				const dx = i * CELL - pointer.x;
				const dy = j * CELL - pointer.y;
				const g = Math.exp( -( dx * dx + dy * dy ) / ( 2 * r2 ) ) * weight;
				const curl = ( mx * dy - my * dx ) / r2;
				const k = j * gridW + i;
				let u = windU[ k ] + g * ( mx - curl * dy );
				let v = windV[ k ] + g * ( my + curl * dx );
				const speed = Math.hypot( u, v );
				if ( speed > windMax ) {
					u *= windMax / speed;
					v *= windMax / speed;
				}
				windU[ k ] = u;
				windV[ k ] = v;
			}
		}
		windAge = 0;
	}

	/**
	 * Knock snow out of the drift where the pointer sweeps through or just over it.
	 *
	 * @param {number} mx   - Pointer velocity, px/s.
	 * @param {number} my   - Pointer velocity, px/s.
	 * @param {number} dist - Distance the pointer moved this frame, px.
	 */
	function kick( mx, my, dist ) {
		const force = Math.min( 1, Math.hypot( mx, my ) / 500 ) * Math.min( 1, dist / 12 );
		const from = Math.max( 0, Math.floor( ( pointer.x - KICK_RADIUS ) / COL ) );
		const to = Math.min( cols - 1, Math.ceil( ( pointer.x + KICK_RADIUS ) / COL ) );
		for ( let c = from; c <= to; c++ ) {
			if ( drift[ c ] < 0.3 ) {
				continue;
			}
			const x = c * COL;
			const top = height - lift[ c ] - drift[ c ];
			const across = 1 - Math.abs( x - pointer.x ) / KICK_RADIUS;
			const down = 1 - Math.abs( top - pointer.y ) / KICK_RADIUS;
			if ( across <= 0 || down <= 0 ) {
				continue;
			}
			const taken = drift[ c ] * across * across * down * force * 0.5;
			drift[ c ] -= taken;
			puffDebt += ( taken * COL ) / PUFF_AREA;
			for ( ; puffDebt >= 1 && puffs < MAX_PUFFS; puffDebt-- ) {
				launch(
					x + Math.random() * COL,
					top + Math.random() * taken,
					mx * 0.3 + ( Math.random() - 0.5 ) * 160,
					Math.min( 0, my ) * 0.3 - 40 - Math.random() * 180,
					PUFF_AREA
				);
			}
		}
		if ( puffs >= MAX_PUFFS ) {
			puffDebt = 0;
		}
	}

	/**
	 * Let stirred air spread out and die down.
	 *
	 * @param {number} dt - Seconds since the last frame.
	 */
	function calm( dt ) {
		const keep = Math.exp( -WIND_DECAY * dt );
		const mix = Math.min( 0.2, dt * 1.5 );
		for ( let j = 1; j < gridH - 1; j++ ) {
			for ( let i = 1; i < gridW - 1; i++ ) {
				const k = j * gridW + i;
				nextU[ k ] =
					( windU[ k ] +
						( windU[ k - 1 ] +
							windU[ k + 1 ] +
							windU[ k - gridW ] +
							windU[ k + gridW ] -
							4 * windU[ k ] ) *
							mix ) *
					keep;
				nextV[ k ] =
					( windV[ k ] +
						( windV[ k - 1 ] +
							windV[ k + 1 ] +
							windV[ k - gridW ] +
							windV[ k + gridW ] -
							4 * windV[ k ] ) *
							mix ) *
					keep;
			}
		}
		[ windU, nextU ] = [ nextU, windU ];
		[ windV, nextV ] = [ nextV, windV ];
	}

	/**
	 * The steady breeze, with an occasional gust from either side.
	 *
	 * @param {number} dt - Seconds since the last frame.
	 * @return {number} Horizontal air speed, px/s.
	 */
	function breeze( dt ) {
		let gusting = 0;
		gustIn -= dt;
		if ( gustIn <= 0 ) {
			gust = {
				strength: ( Math.random() < 0.5 ? -1 : 1 ) * ( 40 + 90 * Math.random() ),
				length: 3 + 3 * Math.random(),
				age: 0,
			};
			gustIn = gust.length + 6 + 14 * Math.random();
		}
		if ( gust ) {
			gust.age += dt;
			if ( gust.age >= gust.length ) {
				gust = null;
			} else {
				gusting = gust.strength * Math.pow( Math.sin( ( Math.PI * gust.age ) / gust.length ), 2 );
			}
		}
		return 14 * Math.sin( time * 0.13 ) + 9 * Math.sin( time * 0.31 + 1.7 ) + gusting;
	}

	/**
	 * Advance the simulation.
	 *
	 * @param {number} dt - Seconds since the last frame.
	 */
	function update( dt ) {
		time += dt;

		if ( pointer.moved ) {
			const dx = pointer.x - pointer.lastX;
			const dy = pointer.y - pointer.lastY;
			const dist = Math.hypot( dx, dy );
			if ( ! pointer.fresh && dist > 0.5 ) {
				const scale = Math.min( 1, ( STIR_MAX * dt ) / dist ) / dt;
				if ( tuning.turbulence > 0 ) {
					stir( dx * scale, dy * scale, dist );
				}
				kick( dx * scale, dy * scale, dist );
			}
			pointer.lastX = pointer.x;
			pointer.lastY = pointer.y;
			pointer.moved = false;
			pointer.fresh = false;
		}

		const windy = windAge < WIND_REST;
		if ( windy ) {
			calm( dt );
			windAge += dt;
			if ( windAge >= WIND_REST ) {
				windU.fill( 0 );
				windV.fill( 0 );
			}
		}

		const wind = breeze( dt );

		for ( let n = flakes.length - 1; n >= 0; n-- ) {
			const f = flakes[ n ];
			let u = 0;
			let v = 0;
			if ( windy ) {
				const gx = Math.min( gridW - 1.001, Math.max( 0, f.x / CELL ) );
				const gy = Math.min( gridH - 1.001, Math.max( 0, f.y / CELL ) );
				const i = Math.floor( gx );
				const j = Math.floor( gy );
				const fx = gx - i;
				const fy = gy - j;
				const k = j * gridW + i;
				u =
					( windU[ k ] * ( 1 - fx ) + windU[ k + 1 ] * fx ) * ( 1 - fy ) +
					( windU[ k + gridW ] * ( 1 - fx ) + windU[ k + gridW + 1 ] * fx ) * fy;
				v =
					( windV[ k ] * ( 1 - fx ) + windV[ k + 1 ] * fx ) * ( 1 - fy ) +
					( windV[ k + gridW ] * ( 1 - fx ) + windV[ k + gridW + 1 ] * fx ) * fy;
			}

			// Near flakes feel the wind most; far ones are behind it.
			const reach = 0.35 + 0.65 * f.z;
			f.phase += f.swayRate * dt;
			const airX =
				( wind + 10 * Math.sin( f.y * 0.006 + time * 0.6 ) + u * 0.7 ) * reach +
				Math.sin( f.phase ) * f.sway;
			const airY = f.fall + v * 0.7 * reach;
			const take = 1 - Math.exp( -f.drag * dt );
			f.vx += ( airX - f.vx ) * take;
			f.vy += ( airY - f.vy ) * take;
			if ( windy ) {
				// Stirred air is rough: scatter flakes in proportion to how hard it is moving.
				const rough = Math.hypot( u, v ) * 5 * dt;
				f.vx += ( Math.random() - 0.5 ) * rough;
				f.vy += ( Math.random() - 0.5 ) * rough;
			}
			f.x += f.vx * dt;
			f.y += f.vy * dt;
			f.spin += f.spinRate * dt;

			if ( f.x < -20 ) {
				f.x += width + 40;
			} else if ( f.x > width + 20 ) {
				f.x -= width + 40;
			}

			let done = f.y > height + 20;
			if ( ! done && maxDrift > 0 && f.vy > 0 && ( f.puff || f.z > LAND_DEPTH ) ) {
				const c = Math.min( cols - 1, Math.max( 0, Math.floor( f.x / COL ) ) );
				if ( f.y >= height - lift[ c ] - drift[ c ] ) {
					settle( f, c );
					done = true;
				}
			}
			if ( done ) {
				if ( f.puff ) {
					flakes[ n ] = flakes[ flakes.length - 1 ];
					flakes.pop();
					puffs--;
				} else {
					spawn( f, false );
				}
			}
		}

		slump( dt );
	}

	/**
	 * Paint the flakes, then the drift over them.
	 */
	function draw() {
		ctx.setTransform( dpr, 0, 0, dpr, 0, 0 );
		ctx.clearRect( 0, 0, width, height );

		// The nearest flakes are out of focus: larger, softer, fainter. They go on last, which is
		// their place in depth, and keeps each sprite's draws together.
		for ( let pass = 0; pass < 2; pass++ ) {
			const sprite = pass ? soft : crisp;
			const scale = pass ? 4.5 : 3.3;
			const fade = pass ? 0.7 : 1;
			for ( let n = 0; n < flakes.length; n++ ) {
				const f = flakes[ n ];
				if ( f.z > 0.85 !== !! pass ) {
					continue;
				}
				const size = f.r * scale;
				ctx.globalAlpha = f.alpha * fade * ( 0.8 + 0.2 * Math.sin( f.spin ) );
				ctx.drawImage( sprite, f.x - size / 2, f.y - size / 2, size, size );
			}
		}

		ctx.globalAlpha = 0.96;
		ctx.lineWidth = 1;
		ctx.strokeStyle = 'rgba(120,140,170,0.4)';
		let c = 0;
		while ( c < cols ) {
			// One shape per stretch of level ground.
			let end = c;
			let snow = false;
			while ( end < cols && lift[ end ] === lift[ c ] ) {
				snow = snow || drift[ end ] > 0.2;
				end++;
			}
			if ( snow ) {
				const base = height - lift[ c ];
				ctx.beginPath();
				ctx.moveTo( c * COL, base );
				ctx.lineTo( c * COL, base - drift[ c ] );
				for ( let i = c; i < end; i++ ) {
					ctx.lineTo( i * COL + COL / 2, base - drift[ i ] );
				}
				ctx.lineTo( end * COL, base - drift[ end - 1 ] );
				ctx.lineTo( end * COL, base );
				const shade = ctx.createLinearGradient( 0, base - maxDrift, 0, base );
				shade.addColorStop( 0, '#fff' );
				shade.addColorStop( 1, '#dce5f1' );
				ctx.fillStyle = shade;
				ctx.fill();
				ctx.stroke();
			}
			c = end;
		}
	}

	/**
	 * Fit the canvas, wind grid, drift and flake count to the viewport.
	 */
	function resize() {
		const w = host.clientWidth;
		const h = host.clientHeight;
		dpr = Math.min( window.devicePixelRatio || 1, 2 );
		canvas.width = Math.round( w * dpr );
		canvas.height = Math.round( h * dpr );

		gridW = Math.ceil( w / CELL ) + 2;
		gridH = Math.ceil( h / CELL ) + 2;
		windU = new Float32Array( gridW * gridH );
		windV = new Float32Array( gridW * gridH );
		nextU = new Float32Array( gridW * gridH );
		nextV = new Float32Array( gridW * gridH );
		windAge = Infinity;

		// A change in height alone (mobile browser chrome) keeps the drift.
		if ( w !== width ) {
			cols = Math.ceil( w / COL ) + 1;
			drift = new Float32Array( cols );
			cap = new Float32Array( cols );
			lift = new Float32Array( cols );
			nextLift = new Float32Array( cols );
			maxDrift = Math.min( 24, Math.max( 10, h * 0.025 ) ) * tuning.drift_depth;
			// Uneven depth, so the drift builds into low mounds rather than a flat band.
			const p1 = Math.random() * TAU;
			const p2 = Math.random() * TAU;
			const p3 = Math.random() * TAU;
			for ( let c = 0; c < cols; c++ ) {
				const x = c * COL;
				const mound =
					0.5 +
					0.25 * Math.sin( x * 0.011 + p1 ) +
					0.15 * Math.sin( x * 0.027 + p2 ) +
					0.1 * Math.sin( x * 0.061 + p3 );
				cap[ c ] = maxDrift * ( 0.45 + 0.55 * mound );
			}
		}

		width = w;
		height = h;

		const wanted = Math.round(
			Math.min( MAX_FLAKES, Math.max( 40, ( w * h ) / FLAKE_AREA ) ) * tuning.flakes
		);
		for ( let n = flakes.length - 1; n >= 0 && flakes.length - puffs > wanted; n-- ) {
			if ( ! flakes[ n ].puff ) {
				flakes.splice( n, 1 );
			}
		}
		while ( flakes.length - puffs < wanted ) {
			const f = {};
			spawn( f, true );
			flakes.push( f );
		}

		scanGround();
	}

	/**
	 * One animation frame.
	 *
	 * @param {number} now - Timestamp, ms.
	 */
	function frame( now ) {
		requestAnimationFrame( frame );

		// Full rate while the pointer is stirring things up or kicked-up snow is in the air.
		const lively = now - pointer.at < LIVELY_MS || windAge < WIND_REST || puffs > 0;
		if ( now - last < ( lively ? FRAME_MS : CALM_MS ) ) {
			return;
		}
		// Cap the step so a tab coming back from the background does not jump.
		const dt = Math.min( 0.05, ( now - last ) / 1000 );
		last = now;

		if ( now - scanned > 1000 ) {
			scanned = now;
			scanGround();
		}
		update( dt );
		draw();
	}

	window.addEventListener(
		'pointermove',
		event => {
			pointer.x = event.clientX;
			pointer.y = event.clientY;
			pointer.at = event.timeStamp;
			pointer.moved = true;
		},
		{ passive: true }
	);
	// A pointer that arrives somewhere new (touch, re-entering the window) has not travelled there.
	const arrive = () => {
		pointer.fresh = true;
	};
	window.addEventListener( 'pointerdown', arrive, { passive: true } );
	document.documentElement.addEventListener( 'pointerleave', arrive, { passive: true } );
	window.addEventListener( 'resize', resize, { passive: true } );

	resize();
	requestAnimationFrame( now => {
		last = now;
		requestAnimationFrame( frame );
	} );
} )();
