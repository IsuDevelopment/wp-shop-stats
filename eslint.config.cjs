// WordPress provides the @wordpress/* packages as shared scripts; they are not installed here.
module.exports = [
	...require( '@wordpress/scripts/config/eslint.config.cjs' ),
	{
		rules: {
			'import/no-unresolved': [ 'error', { ignore: [ '^@wordpress/' ] } ],
			'import/no-extraneous-dependencies': 'off',
		},
	},
];
