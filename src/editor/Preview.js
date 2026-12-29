import { Spinner } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

export default function Preview( { url, before, busy } ) {
	const [ position, setPosition ] = useState( 50 );

	return (
		<div className="jcore-banaani-preview">
			{ url && (
				<div className="jcore-banaani-preview__images">
					<img
						src={ url }
						alt={ __( 'Current version', 'jcore-banaani' ) }
						style={
							before
								? { clipPath: `inset(0 0 0 ${ position }%)` }
								: undefined
						}
					/>
					{ before && (
						<>
							<img
								className="jcore-banaani-preview__before"
								src={ before }
								alt={ __(
									'Previous version',
									'jcore-banaani'
								) }
								style={ {
									clipPath: `inset(0 ${
										100 - position
									}% 0 0)`,
								} }
							/>
							<span
								className="jcore-banaani-preview__line"
								style={ { left: `${ position }%` } }
							/>
							<input
								type="range"
								min="0"
								max="100"
								value={ position }
								aria-label={ __(
									'Compare before and after',
									'jcore-banaani'
								) }
								onChange={ ( event ) =>
									setPosition( Number( event.target.value ) )
								}
							/>
						</>
					) }
				</div>
			) }
			{ ! url && ! busy && (
				<p className="jcore-banaani-preview__empty">
					{ __(
						'Describe an image to create it here.',
						'jcore-banaani'
					) }
				</p>
			) }
			{ busy && (
				<div className="jcore-banaani-preview__busy" role="status">
					<Spinner />
					{ busy }
				</div>
			) }
		</div>
	);
}
