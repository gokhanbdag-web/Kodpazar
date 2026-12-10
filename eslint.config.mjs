export default [{
  files: ['assets/app.js'],
  languageOptions: { ecmaVersion: 2020, sourceType: 'script', globals: { document: 'readonly', window: 'readonly' } },
  rules: {
    'no-undef': 'error', 'no-unused-vars': 'error', 'no-eval': 'error',
    'no-implied-eval': 'error', 'no-new-func': 'error', 'no-unreachable': 'error',
    'no-dupe-keys': 'error', 'no-dupe-args': 'error', 'no-constant-condition': 'error',
    'no-unsafe-finally': 'error', 'no-redeclare': 'error'
  }
}];
